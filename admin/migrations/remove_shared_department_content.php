<?php
/**
 * Deletes the shared 'department_page' tabs and FAQs, once every department has its own copy.
 * Run it after add_department_tab_content.php and after the updated files are in place.
 * Back up `faq_meta` and `tenderdetail_page_meta_content` first. Safe to run more than once.
 *
 * Local: set HTTP_HOST=localhost first, e.g.
 *   $env:HTTP_HOST='localhost'; php admin/admin/migrations/remove_shared_department_content.php
 * Live:  php admin/migrations/remove_shared_department_content.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

include __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/tab_content.php';

migrate_remove_shared_content($con, 'department');
