<?php
/**
 * Deletes the shared 'state_page' tabs and FAQs, once every state has its own copy.
 * Run it after add_state_tab_content.php and after the updated files are in place.
 * Back up `faq_meta` and `tenderdetail_page_meta_content` first. Safe to run more than once.
 *
 * Local: set HTTP_HOST=localhost first, e.g.
 *   $env:HTTP_HOST='localhost'; php admin/admin/migrations/remove_shared_state_content.php
 * Live:  php admin/migrations/remove_shared_state_content.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

include __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/state_content.php';

if (!mysqli_num_rows(mysqli_query($con, "SHOW COLUMNS FROM `faq_meta` LIKE 'state_id'"))) {
    fwrite(STDERR, "Run add_state_tab_content.php first. Nothing deleted.\n");
    exit(1);
}

// At least one state must hold its own copy, or this would delete the only one
$copied = mysqli_fetch_row(mysqli_query($con, "SELECT COUNT(DISTINCT `state_id`) FROM `faq_meta` WHERE `type` = '" . STATE_FAQ_TYPE . "'"))[0];
if (!$copied) {
    fwrite(STDERR, "No state has its own FAQs yet. Run add_state_tab_content.php first. Nothing deleted.\n");
    exit(1);
}

foreach (array('faq_meta', 'tenderdetail_page_meta_content') as $table) {
    if (!mysqli_query($con, "DELETE FROM `$table` WHERE `type` = 'state_page'")) {
        fwrite(STDERR, mysqli_error($con) . "\n");
        exit(1);
    }
    echo "$table: " . mysqli_affected_rows($con) . " shared row(s) deleted\n";
}
echo "$copied state(s) keep their own content\nDone\n";
