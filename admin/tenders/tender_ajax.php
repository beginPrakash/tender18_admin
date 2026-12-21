<?php

include '../includes/authentication.php';
include '../../elasticsearch/all-tenders/index_sync.php';
include '../../elasticsearch/new-tenders/index_sync.php';

error_reporting(0);

// Large sheets (8,000+ rows) run past PHP's default time limit; let the import finish
set_time_limit(0);

/**
 * Normalizes and parses monetary/currency values into a valid numeric format suitable for MySQL DECIMAL(15,2) columns.
 *
 * Requirements:
 * - Trims whitespace.
 * - Removes currency symbols (₹, $, €, £, Rs, INR, etc.).
 * - Removes comma thousand separators (,).
 * - Preserves decimal values ONLY if present in the source input (does not auto-append .00).
 * - Returns null for invalid, empty, or non-numeric values.
 *
 * Examples:
 * - "₹ 2,46,000.00" -> "246000.00"
 * - "2,46,000.00"   -> "246000.00"
 * - "₹2,46,000"     -> "246000"
 * - "2,46,000"      -> "246000"
 * - "246000"        -> "246000"
 * - "0"             -> "0"
 * - "" / null       -> null
 *
 * @param mixed $value Source monetary value from Excel cell or string/numeric input
 * @return string|null Cleaned numeric string or null if empty/invalid
 */
if (!function_exists('parseTenderAmount')) {
    function parseTenderAmount($value) {
        if ($value === null || $value === '' || !is_scalar($value)) {
            return null;
        }

        // Convert value to string and trim leading/trailing whitespace
        $cleaned = trim((string)$value);

        if ($cleaned === '') {
            return null;
        }

        // Remove legacy 'value' suffix if attached during cell reading
        if (substr($cleaned, -5) === 'value') {
            $cleaned = substr($cleaned, 0, -5);
            $cleaned = trim($cleaned);
        }

        if ($cleaned === '') {
            return null;
        }

        // Remove Indian Rupee symbol (₹) and other common currency symbols / prefixes
        $cleaned = str_replace('₹', '', $cleaned);
        $cleaned = preg_replace('/[\x{20B9}\$€£]|(?:\b(?:Rs|INR)\b\.?)/ui', '', $cleaned);

        // Remove comma thousand separators
        $cleaned = str_replace(',', '', $cleaned);

        // Trim whitespace remaining after symbol removal
        $cleaned = trim($cleaned);

        // Validate numeric format (optional negative sign, digits, optional decimal point with digits)
        if (!preg_match('/^-?\d+(\.\d+)?$/', $cleaned)) {
            return null;
        }

        return $cleaned;
    }
}

function parseTenderDate($value) {
    // Empty / NULL input
    if ($value === null || trim((string)$value) === '') {
        return null;
    }

    $value = trim((string)$value);

    // Excel numeric date
    if (is_numeric($value)) {
        return date(
            'Y-m-d',
            excel_date_to_timestamp($value)
        );
    }

    // DD-MM-YYYY
    $date = DateTime::createFromFormat('d-m-Y', $value);

    if ($date !== false) {
        return $date->format('Y-m-d');
    }

    // DD/MM/YYYY
    $date = DateTime::createFromFormat('d/m/Y', $value);

    if ($date !== false) {
        return $date->format('Y-m-d');
    }

    // Invalid date
    return null;
}


// Include PhpSpreadsheet (replaces PHPExcel, which does not run on PHP 8)

require '../includes/excel.php';



$new_tenders_index = ES_INDEXES['NEW'];
$all_india_tenders_index = ES_INDEXES['ALL'];

// The sheet is imported in chunks: each request handles $chunk_size rows and returns JSON, and
// index.php keeps calling until "done". One long request could hit a server/proxy timeout, which
// left the page without any message and led to the same sheet being uploaded twice.
$chunk_size = 250;

// Anything echoed below (warnings, ES output) would break the JSON response.
ob_start();

function tender_import_response($data)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Only files from the upload folder can be imported.
$newFileName = realpath(__DIR__ . '/../uploads/tender_uploads') . DIRECTORY_SEPARATOR . basename((string)($_POST['filename'] ?? ''));
$offset = max(0, (int)($_POST['offset'] ?? 0));

// The sheet is read once into a JSON-lines cache (line 0 = header, line N = sheet row N + 1).
$rows_cache = $newFileName . '.rows.jsonl';

$logfilename1 =  'error-logs.txt';
$logfilelocation1 = dirname(__FILE__) . '/' . $logfilename1;

if (!preg_match('/\.xlsx?$/i', $newFileName) || !is_file($newFileName)) {
    tender_import_response(['status' => 'error', 'message' => 'Uploaded file not found. Please upload the sheet again.']);
}

// One import at a time: two runs at once would both pass the duplicate check below
// and would read the same last_ref_id.
$lock_data = mysqli_query($con, "SELECT GET_LOCK('tender18_tender_import', 120) AS got_lock");
$lock_row = $lock_data ? mysqli_fetch_assoc($lock_data) : null;
if (!$lock_row || (int)$lock_row['got_lock'] !== 1) {
    tender_import_response(['status' => 'error', 'message' => 'Another tender upload is still running. Please try again in a few minutes.']);
}

if ($offset === 0 || !is_file($rows_cache)) {

    ini_set('memory_limit', '1024M');

    // Now you can process the Excel file using PhpSpreadsheet
    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($newFileName);
    $reader->setReadDataOnly(true);
    $objPHPExcel = $reader->load($newFileName);
    $worksheet = $objPHPExcel->getActiveSheet();

    // Get the highest row and column in the worksheet
    $highestRow = $worksheet->getHighestRow();
    $highestColumn = $worksheet->getHighestColumn();
    $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);

    $cache_handle = fopen($rows_cache, 'w');

    for ($row = 1; $row <= $highestRow; $row++) {
        $rowData = array();
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $cellValue = $worksheet->getCell([$col, $row])->getValue();
            $rowData[] = ($cellValue === null || $cellValue === '') ? null : $cellValue;
        }
        fwrite($cache_handle, json_encode($rowData) . "\n");
    }

    fclose($cache_handle);
    $objPHPExcel->disconnectWorksheets();
    unset($objPHPExcel, $worksheet, $reader);

    if ($offset === 0) {
        // New upload: start a fresh error log
        $fileHandle = fopen($logfilelocation1, 'w');
        fclose($fileHandle);
    }
}

// Load only this chunk's rows from the cache
$cache_file = new SplFileObject($rows_cache);
$cache_file->seek(PHP_INT_MAX);
$total_rows = $cache_file->key(); // data rows (header line excluded)
if ($cache_file->current() === '' || $cache_file->current() === false) {
    $total_rows--;
}

$results = [];
$cache_file->seek($offset + 1);
for ($n = 0; $n < $chunk_size && !$cache_file->eof(); $n++) {
    $line = trim((string)$cache_file->current());
    if ($line !== '') {
        $results[$offset + 1 + $n] = json_decode($line, true);
    }
    $cache_file->next();
}
$cache_file = null;

$count_inserted = 0;
$count_duplicates = 0;
$count_errors = 0;

// Read after taking the lock, so each chunk continues from the last saved Ref No
$tender_ref_no = 0;
$header_data = mysqli_query($con, "SELECT `value` FROM `settings` where `key` ='last_ref_id'");
if ($header_data && $header_row = mysqli_fetch_assoc($header_data)) {
    $tender_ref_no = (int)$header_row['value'];
}
if ($header_data) mysqli_free_result($header_data);



foreach ($results as $i => $sheet_row) {

    if (!is_array($sheet_row) || !array_filter($sheet_row, function ($v) { return $v !== null && $v !== ''; })) {
        continue; // blank row
    }




    $error_print = "";

    $error_print_status = false;

    $error_print_status1 = false;



    $tender_title = $results[$i][0];

    $tender_id = $results[$i][1];

    $tender_agency = $results[$i][2];

    $tender_pincode = $results[$i][3];

    $tender_city = $results[$i][4];

    $tender_state = $results[$i][5];

    $tender_value = parseTenderAmount($results[$i][6]);

    $tender_fee = parseTenderAmount($results[$i][7]);

    $tender_emd = parseTenderAmount($results[$i][8]);

    $documents = $results[$i][12];

    $tender_department = $results[$i][13];

    $boq_title = $results[$i][14];

    $tender_type = $results[$i][15];

    $tender_related_keywords = $results[$i][16];

    $publish_date = parseTenderDate($results[$i][9]);
    $due_date     = parseTenderDate($results[$i][10]);
    $opening_date = parseTenderDate($results[$i][11]);

    // Prepare dates for SQL
    $publish_date_sql = ($publish_date === null)
        ? "NULL"
        : "'" . mysqli_real_escape_string($con, $publish_date) . "'";

    $due_date_sql = ($due_date === null)
        ? "NULL"
        : "'" . mysqli_real_escape_string($con, $due_date) . "'";

    $opening_date_sql = ($opening_date === null)
    ? "NULL"
    : "'" . mysqli_real_escape_string($con, $opening_date) . "'";



    // $publish_timestap = excel_date_to_timestamp($results[$i][9]);

    // $due_timestap = excel_date_to_timestamp($results[$i][10]);

    // $opening_timestap = excel_date_to_timestamp($results[$i][11]);



    // $publish_date = date('Y-m-d', $publish_timestap);

    // $due_date = date('Y-m-d', $due_timestap);

    // $opening_date = date('Y-m-d', $opening_timestap);



    if (empty($tender_value)) {

        $tender_value = 'Refer Document';
    } else {

        $tender_value = str_replace("value", "", $tender_value);
    }

    if (empty($tender_fee)) {

        $tender_fee = 'Refer Document';
    } else {

        $tender_fee = str_replace("value", "", $tender_fee);
    }

    if (empty($tender_emd)) {

        $tender_emd = 'Refer Document';
    } else {

        $tender_emd = str_replace("value", "", $tender_emd);
    }


// Escape once only
$tender_city    = mysqli_real_escape_string($con, $tender_city);
$tender_state   = mysqli_real_escape_string($con, $tender_state);
$tender_pincode = mysqli_real_escape_string($con, $tender_pincode);

if (!empty($tender_pincode)) {

    // 1️⃣ Try by ZIPCODE (fastest if indexed)
    $sql = "SELECT city, state 
            FROM tender_zipcodes 
            WHERE zipcode = '$tender_pincode' 
            LIMIT 1";

    $result = mysqli_query($con, $sql);

    if ($result && $row = mysqli_fetch_assoc($result)) {

        $tender_city  = $row['city'];
        $tender_state = $row['state'];

        if ($result) mysqli_free_result($result);

    } else {

        if ($result) mysqli_free_result($result);

        // 2️⃣ If zipcode not found → try by CITY
        if (!empty($tender_city)) {

            $sql2 = "SELECT state 
                     FROM tender_zipcodes 
                     WHERE city = '$tender_city' 
                     LIMIT 1";

            $result2 = mysqli_query($con, $sql2);

            if ($result2 && $row2 = mysqli_fetch_assoc($result2)) {

                $tender_state   = $row2['state'];
                $tender_pincode = "";

            } else {
                $error_print_status = true;
            }

            if ($result2) mysqli_free_result($result2);

        } else {
            $error_print_status = true;
        }
    }

}
elseif (!empty($tender_city)) {

    // 3️⃣ Only city provided
    $sql3 = "SELECT state 
             FROM tender_zipcodes 
             WHERE city = '$tender_city' 
             LIMIT 1";

    $result3 = mysqli_query($con, $sql3);

    if ($result3 && $row3 = mysqli_fetch_assoc($result3)) {

        $tender_state   = $row3['state'];
        $tender_pincode = "";

    } else {
        $error_print_status = true;
    }

    if ($result3) mysqli_free_result($result3);

}
elseif (!empty($tender_state)) {

    // 4️⃣ Only state provided
    $sql4 = "SELECT state 
             FROM tender_zipcodes 
             WHERE state = '$tender_state' 
             LIMIT 1";

    $result4 = mysqli_query($con, $sql4);

    if (!$result4 || !mysqli_fetch_assoc($result4)) {
        $error_print_status = true;
    }

    if ($result4) mysqli_free_result($result4);

}
else {

    $error_print_status = true;

}



    if (empty($tender_city) && empty($tender_pincode) && empty($tender_state)) {

        $error_print_status = true;
    }



    if ($error_print_status) {

        $error_print = $tender_id . " Invalid city/state";
    }



    if (!empty($tender_agency)) {

        $tenders_data = mysqli_query($con, "SELECT * FROM `tender_agencies` where `pseudo_name`='" . mysqli_real_escape_string($con, $tender_agency) . "'");

        $tenders_result = $tenders_data ? mysqli_num_rows($tenders_data) : 0;

        if ($tenders_result > 0) {

            $data = mysqli_fetch_assoc($tenders_data);

            $tender_agency = $data['agency_name'];
        } else {

            $error_print_status1 = true;
        }

        if ($tenders_data) mysqli_free_result($tenders_data);
    }



    if ($error_print_status1) {

        if (!empty($error_print)) {

            $error_print .= " and Invalid agency";
        } else {

            $error_print = $tender_id . " Invalid agency";
        }
    }



    if (!empty($error_print)) {

        $count_errors++;

        file_put_contents($logfilelocation1, $error_print . PHP_EOL, FILE_APPEND);
    }



    if (!empty($tender_state)) {

        $tender_state = $tender_state;
    }



    $tender_title = mysqli_real_escape_string($con, $tender_title);

    $tender_agency = mysqli_real_escape_string($con, $tender_agency);

    $tender_department = mysqli_real_escape_string($con, $tender_department);

    $boq_title = mysqli_real_escape_string($con, $boq_title);

    $tender_type = mysqli_real_escape_string($con, $tender_type);

    $tender_related_keywords = mysqli_real_escape_string($con, $tender_related_keywords);



    // Skip tenders that already exist, whether earlier in this sheet or from a previous upload.
    // The same tender is scraped once per e-procurement portal, so `department` (and the
    // document link / publish date) can differ between copies and is deliberately not compared.
    // tender_id alone is not enough: one tender_id can cover several titles, cities or due dates.
    $is_duplicate = false;

    if (!$error_print_status && !$error_print_status1) {

        $duplicate_data = mysqli_query($con, "SELECT ref_no FROM tenders_all
            WHERE tender_id = '" . mysqli_real_escape_string($con, $tender_id) . "'
            AND title = '" . $tender_title . "'
            AND agency_type = '" . $tender_agency . "'
            AND pincode = '" . $tender_pincode . "'
            AND city = '" . $tender_city . "'
            AND state = '" . $tender_state . "'
            AND due_date <=> " . $due_date_sql . "
            LIMIT 1");

        if ($duplicate_data && $duplicate_row = mysqli_fetch_assoc($duplicate_data)) {

            $is_duplicate = true;
            $count_duplicates++;

            file_put_contents($logfilelocation1, $tender_id . " Duplicate skipped, already exists as Ref No " . $duplicate_row['ref_no'] . PHP_EOL, FILE_APPEND);
        }

        if ($duplicate_data) mysqli_free_result($duplicate_data);
    }



    if (!$error_print_status && !$error_print_status1 && !$is_duplicate) {

        $tender_ref_no = $tender_ref_no + 1;

        $q1 = "INSERT INTO tenders_posts(`title`, `tender_id`, `ref_no`, `agency_type`, `due_date`, `tender_value`, `pincode`, `publish_date`, `tender_fee`, `tender_emd`, `documents`, `city`, `state`, `department`, `description`, `tender_type`, `opening_date`,`tender_related_keywords`) VALUES ('" . $tender_title . "', '" . $tender_id . "', '" . $tender_ref_no . "', '" . $tender_agency . "', " . $due_date_sql . ", '" . $tender_value . "', '" . $tender_pincode . "', " . $publish_date_sql . ", '" . $tender_fee . "', '" . $tender_emd . "', '" . $documents . "', '" . $tender_city . "', '" . $tender_state . "', '" . $tender_department . "', '" . $boq_title . "', '" . $tender_type . "', " . $opening_date_sql . ",'" . $tender_related_keywords . "')";

        $sql1 = mysqli_query($con, $q1);

        if ($sql1) {
            $count_inserted++;
        } else {
            $count_errors++;
            file_put_contents($logfilelocation1, $tender_id . " Not saved: " . mysqli_error($con) . PHP_EOL, FILE_APPEND);
        }

        // Sync with new tenders
        $new_tender_inserted_id = mysqli_insert_id($con);
        if ($new_tender_inserted_id > 0) {
            sync_new_tender_by_id($new_tender_inserted_id, $new_tenders_index);
        }

        //save data in all tenders table
        $all1_query = "INSERT INTO tenders_all(`title`, `tender_id`, `ref_no`, `agency_type`, `due_date`, `tender_value`, `pincode`, `publish_date`, `tender_fee`, `tender_emd`, `documents`, `city`, `state`, `department`, `description`, `tender_type`, `opening_date`, `tenders`, `tender_related_keywords`) VALUES ('" . $tender_title . "', '" . $tender_id . "', '" . $tender_ref_no . "', '" . $tender_agency . "', " . $due_date_sql . ", '" . $tender_value . "', '" . $tender_pincode . "', " . $publish_date_sql . ", '" . $tender_fee . "', '" . $tender_emd . "', '" . $documents . "', '" . $tender_city . "', '" . $tender_state . "', '" . $tender_department . "', '" . $boq_title . "', '" . $tender_type . "', " . $opening_date_sql . ", 'new', '" . $tender_related_keywords . "')";

        $all1_result = mysqli_query($con, $all1_query);

        // Sync with all tenders
        $insertedId = mysqli_insert_id($con);
        if ($insertedId > 0) {
            sync_tender_by_id($insertedId, $all_india_tenders_index);
        }

        mysqli_query($con, "UPDATE settings SET value = '$tender_ref_no' WHERE `key`='last_ref_id'");
    }



}

$processed = min($offset + $chunk_size, $total_rows);
$done = $processed >= $total_rows;

if ($done) {
    @unlink($rows_cache);
}

mysqli_query($con, "SELECT RELEASE_LOCK('tender18_tender_import')");

tender_import_response([
    'status'     => 'ok',
    'total'      => $total_rows,
    'processed'  => $processed,
    'inserted'   => $count_inserted,
    'duplicates' => $count_duplicates,
    'errors'     => $count_errors,
    'done'       => $done,
]);
