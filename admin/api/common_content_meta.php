<?php
include '../includes/connection.php';
include '../includes/functions.php';
header("Content-Type: application/json");
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

// Get the raw POST data
$rawData = file_get_contents("php://input");
// Decode the JSON data
$postData = json_decode($rawData, true);

$endpoint = isset($postData['endpoint']) ? $postData['endpoint'] : '';

switch ($endpoint) {
    case 'getcommonMetaData':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $result = get_results($con, $postData);
        } else {
            $result = null;
        }
        break;
    default:
        $result = null;
}

function get_results($con, $postData)
{

    $ref_no = mysqli_real_escape_string($con, (string)($postData['ref_no'] ?? ''));
    $type = mysqli_real_escape_string($con, (string)($postData['type'] ?? ''));
    $meta_arr = [];
    $tender_arr = [];
    $tender_data = mysqli_query($con, "SELECT * FROM `tenders_all` where `ref_no`='$ref_no'");
    $tender_result = $tender_data ? mysqli_num_rows($tender_data) : 0;
    if ($tender_result == 1) {
        while ($tender_row = mysqli_fetch_assoc($tender_data)) {
            $tender_arr =  $tender_row;
        }
    }

    // Not in tenders_all: look in the same tables tender-details.php reads,
    // so a tender shown on the page also gets its meta content.
    if (empty($tender_arr) && $ref_no !== '') {
        foreach (array('tenders_posts', 'tenders_live', 'tenders_archive') as $tender_table) {
            $fallback_data = mysqli_query($con, "SELECT * FROM `$tender_table` WHERE `ref_no`='$ref_no' order by id desc limit 1");
            if ($fallback_data && ($fallback_row = mysqli_fetch_assoc($fallback_data))) {
                $tender_arr = $fallback_row;
                break;
            }
        }
    }

    // Placeholder replacements: FAQs use ucwords() on the title, meta keeps it as stored (unchanged behaviour).
    list($faq_search, $faq_replace) = build_tender_placeholders($tender_arr, true);
    list($search, $replace) = build_tender_placeholders($tender_arr, false);

    
    $meta_data = mysqli_query($con, "SELECT * FROM `tenderdetail_page_meta_content` where `type`= '$type' ");
    
    $meta_result = mysqli_num_rows($meta_data);
    if ($meta_result == 1) {
        while ($row = mysqli_fetch_assoc($meta_data)) {
            $meta_arr =  $row;
        }
    }


    $faq_data = mysqli_query($con, "SELECT * FROM `faq_meta` where `type`= '$type' order by id desc");

    $faq_result = mysqli_num_rows($faq_data);

    if ($faq_result > 0) {

        $count = 0;

        while ($row = mysqli_fetch_assoc($faq_data)) {

            $result['faqs'][$count]['faq_id'] = $row['id'];
            $result['faqs'][$count]['title'] = str_replace($faq_search, $faq_replace, $row['title']);
            $result['faqs'][$count]['description'] = str_replace($faq_search, $faq_replace, $row['description']);
            $count++;
        }
    }else{
        $result['faqs'] = [];
    }



    if(!empty($meta_arr) && !empty($tender_arr)){
        $result['meta']['title'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['title']));
        $result['meta']['description'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['description']));
        $result['meta']['keywords'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['keywords']));
        $result['meta']['h1'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['h1']));
        $result['meta']['content'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['content']));
        $result['meta']['tab_title'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_title']));
        $result['meta']['tab_description'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_description']));
        $result['meta']['tab_title2'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_title2']));
        $result['meta']['tab_description2'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_description2']));
        $result['meta']['tab_title3'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_title3']));
        $result['meta']['tab_description3'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_description3']));
        $result['meta']['tab_title4'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_title4']));
        $result['meta']['tab_description4'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['tab_description4']));
        $result['meta']['faq_main_title'] = latin1_to_utf8(str_replace($search, $replace, $meta_arr['faq_main_title']));
        
    }
    return $result;

}

/**
 * Builds the search/replace lists for the tender detail placeholders.
 * Existing tokens (Agency, Keywords, State, City, Title) give the same output as before.
 */
function build_tender_placeholders($tender_arr, $title_ucwords)
{
    $ag_name = ucwords(str_replace("-", " ", $tender_arr['agency_type'] ?? ''));
    $keywords = $tender_arr['tender_related_keywords'] ?? '';
    $state = ucwords(str_replace("-", " ", $tender_arr['state'] ?? ''));
    $city = ucwords(str_replace("-", " ", $tender_arr['city'] ?? ''));
    // Source = department column, formatted like the other meta pages, e.g. "telangana eprocurement" -> "Telangana Eprocurement"
    $source = ucwords(str_replace("-", " ", $tender_arr['department'] ?? ''));
    $tend_title = $tender_arr['title'] ?? '';
    if ($title_ucwords) {
        $tend_title = ucwords($tend_title);
    }

    $has_tender = !empty($tender_arr);

    // Keep this order: the first five are replaced in the same order as the original code.
    $search = array(
        "(Agency)", "(Keywords)", "(State)", "(City)", "(Title)",
        "(T18RefNo)", "(TenderID)", "(TenderValue)", "(TenderEMD)", "(PublishedDate)", "(DueDate)",
        "(Source)",
    );
    $replace = array(
        $ag_name, $keywords, $state, $city, $tend_title,
        $tender_arr['ref_no'] ?? '',
        $tender_arr['tender_id'] ?? '',
        $has_tender ? format_tender_amount_short($tender_arr['tender_value'] ?? null) : '',
        $has_tender ? format_tender_amount_short($tender_arr['tender_emd'] ?? null) : '',
        $has_tender ? format_tender_date($tender_arr['publish_date'] ?? null) : '',
        $has_tender ? format_tender_date($tender_arr['due_date'] ?? null) : '',
        $source,
    );

    return array($search, $replace);
}

/** Same format as the detail page cards (tender-details.php): "M d, Y", "-" when missing. */
function format_tender_date($value)
{
    if (empty($value) || strpos((string)$value, '0000-00-00') === 0) {
        return '-';
    }
    $time = strtotime($value);
    return $time === false ? '-' : date('M d, Y', $time);
}

/** PHP copy of formatIndianAmount() in nextjs/src/utils/utils.js: 1.25Cr / 4.5L / 12K / Refer Document. */
function format_tender_amount_short($val)
{
    if ($val === null) {
        return '-';
    }
    $trimmed = trim((string)$val);
    if ($trimmed === '') {
        return '-';
    }
    $stripped = preg_replace('/^(₹|\$|€|£|rs\.?|inr)\s*/iu', '', $trimmed);
    if (preg_match('/[a-zA-Z]/', $stripped)) {
        return (string)$val;
    }
    $cleaned = preg_replace('/[^0-9.\-]/', '', $stripped);
    if ($cleaned === '' || !is_numeric($cleaned)) {
        return (string)$val;
    }
    $num = (float)$cleaned;
    if ($num == 0) {
        return 'Refer Document';
    }

    $abs = abs($num);
    $div = 1;
    $suffix = '';
    if ($abs >= 10000000) {
        $div = 10000000;
        $suffix = 'Cr';
    } elseif ($abs >= 100000) {
        $div = 100000;
        $suffix = 'L';
    } elseif ($abs >= 1000) {
        $div = 1000;
        $suffix = 'K';
    }

    // Half-to-even rounding to 2 decimals, as roundHalfToEven() in utils.js
    $n = ($num / $div) * 100;
    $i = floor($n);
    if (abs(($n - $i) - 0.5) < 1e-8) {
        $rounded = (fmod($i, 2) == 0 ? $i : $i + 1) / 100;
    } else {
        $rounded = round($n) / 100;
    }

    $text = rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    return $text . $suffix;
}

if ($result === null) {
    echo json_encode(array("status" => "error"));
} else {
    echo json_encode(array("status" => " success", "data" => $result));
}
die();
