<?php
/**
 * Gives every department its own tab + FAQ content.
 *  - `departments`: 4 tab titles, 4 tab descriptions, faq_main_title
 *  - `faq_meta`: department_id + index
 *  - copies the shared 'department_page' content into each department, "(Source)" replaced by its name
 *
 * Safe to run more than once: only a department with no tab content and no FAQs is filled.
 * Back up `departments` and `faq_meta` first.
 *
 * Local: set HTTP_HOST=localhost first, e.g.
 *   $env:HTTP_HOST='localhost'; php admin/admin/migrations/add_department_tab_content.php
 * Live:  php admin/migrations/add_department_tab_content.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

include __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/tab_content.php';

migrate_add_entity_content($con, 'department');
