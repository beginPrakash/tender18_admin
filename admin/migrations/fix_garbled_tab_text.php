<?php
/**
 * Repairs text that was saved with the wrong encoding in the state and department
 * content, e.g. "Tender18â€™s". Covers their shared tabs + FAQs, their own FAQs and the text
 * fields of `states` and `departments`. Only the exact sequences below are replaced.
 * Run it BEFORE add_state_tab_content.php / add_department_tab_content.php.
 *
 * Without --apply it only reports. Safe to run more than once. Back up the tables first.
 *
 * Local: set HTTP_HOST=localhost first, e.g.
 *   $env:HTTP_HOST='localhost'; php admin/admin/migrations/fix_garbled_tab_text.php
 * Live:  php admin/migrations/fix_garbled_tab_text.php
 *        php admin/migrations/fix_garbled_tab_text.php --apply
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

include __DIR__ . '/../includes/connection.php';

$apply = in_array('--apply', $argv, true);

// Text is checked as the website receives it. A server whose connection is latin1 stores the text
// differently but shows it correctly, so there this script finds nothing to repair.
echo 'Connection charset: ' . mysqli_character_set_name($con) . "\n";

$prefix = "\u{E2}\u{20AC}"; // â€
$map = array(
    $prefix . "\u{201C}" => "\u{2013}", // en dash
    $prefix . "\u{201D}" => "\u{2014}", // em dash
    $prefix . "\u{2DC}" => "\u{2018}",  // left single quote
    $prefix . "\u{2122}" => "\u{2019}", // apostrophe
    $prefix . "\u{153}" => "\u{201C}",  // left double quote
    $prefix . "\u{9D}" => "\u{201D}",   // right double quote
    $prefix . "\u{A6}" => "\u{2026}",   // ellipsis
    "\u{E2}\u{201A}\u{B9}" => "\u{20B9}", // rupee
    // Original character lost; between spaces it was a dash in every known case
    " \u{EF}\u{BF}\u{BD} " => " \u{2013} ",
    " \u{FFFD} " => " \u{2013} ",
);
// Anything that still looks garbled after the repair is listed for a manual check
$suspicious = '/.{0,30}(?:\x{E2}\x{20AC}|\x{C3}[\x{80}-\x{BF}]|\x{EF}\x{BF}\x{BD}|\x{FFFD}).{0,30}/u';

$tables = array(
    'tenderdetail_page_meta_content' => "`type` IN ('state_page', 'department_page')",
    'faq_meta' => "`type` IN ('state_page', 'state_individual', 'department_page', 'department_individual')",
    'states' => '1',
    'departments' => '1',
);

$total = 0;
$leftover = 0;
foreach ($tables as $table => $where) {
    $fixed_rows = 0;
    $fixed_spots = 0;
    $rows = mysqli_fetch_all(mysqli_query($con, "SELECT * FROM `$table` WHERE $where"), MYSQLI_ASSOC);
    foreach ($rows as $row) {
        $set = array();
        foreach ($row as $column => $value) {
            if (!is_string($value) || $column === 'id') {
                continue;
            }
            $fixed = strtr($value, $map);
            if ($fixed !== $value) {
                foreach ($map as $bad => $good) {
                    $fixed_spots += substr_count($value, $bad);
                }
                $set[] = "`$column` = '" . mysqli_real_escape_string($con, $fixed) . "'";
            }
            if (preg_match_all($suspicious, $fixed, $matches)) {
                foreach ($matches[0] as $text) {
                    echo "  CHECK $table id {$row['id']} $column: $text\n";
                    $leftover++;
                }
            }
        }
        if ($set) {
            if ($apply && !mysqli_query($con, "UPDATE `$table` SET " . implode(', ', $set) . " WHERE `id` = " . (int) $row['id'])) {
                fwrite(STDERR, mysqli_error($con) . "\n");
                exit(1);
            }
            $fixed_rows++;
        }
    }
    echo "$table: $fixed_spots spot(s) in $fixed_rows row(s) " . ($apply ? 'repaired' : 'to repair') . "\n";
    $total += $fixed_spots;
}

if ($leftover) {
    echo "$leftover spot(s) need a manual check (listed above)\n";
}
echo $apply || !$total ? "Done\n" : "Nothing changed yet. Run again with --apply to repair.\n";
