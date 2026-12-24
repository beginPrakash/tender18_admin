<?php
/**
 * Gives every state its own tab + FAQ content.
 *  - `states`: 4 tab titles, 4 tab descriptions, faq_main_title
 *  - `faq_meta`: state_id (NULL = shared FAQ) + index
 *  - copies the shared 'state_page' content into each state, "(State)" replaced by its name
 *
 * Safe to run more than once: only a state with no tab content and no FAQs is filled.
 * Back up `states` and `faq_meta` first.
 *
 * Local: set HTTP_HOST=localhost first, e.g.
 *   $env:HTTP_HOST='localhost'; php admin/admin/migrations/add_state_tab_content.php
 * Live:  php admin/migrations/add_state_tab_content.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

include __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/state_content.php';

function run_or_stop($con, $sql)
{
    if (!mysqli_query($con, $sql)) {
        fwrite(STDERR, mysqli_error($con) . "\n");
        exit(1);
    }
}

$after = 'content';
foreach (STATE_TAB_FIELDS as $field) {
    if (!mysqli_num_rows(mysqli_query($con, "SHOW COLUMNS FROM `states` LIKE '$field'"))) {
        $type = strpos($field, 'description') !== false ? 'MEDIUMTEXT' : ($field === 'faq_main_title' ? 'VARCHAR(255)' : 'VARCHAR(500)');
        run_or_stop($con, "ALTER TABLE `states` ADD `$field` $type NULL DEFAULT NULL AFTER `$after`");
        echo "Added column states.$field\n";
    }
    $after = $field;
}

if (!mysqli_num_rows(mysqli_query($con, "SHOW COLUMNS FROM `faq_meta` LIKE 'state_id'"))) {
    run_or_stop($con, "ALTER TABLE `faq_meta` ADD `state_id` INT NULL DEFAULT NULL AFTER `type`");
    echo "Added column faq_meta.state_id\n";
}
if (!mysqli_num_rows(mysqli_query($con, "SHOW INDEX FROM `faq_meta` WHERE Key_name = 'faq_meta_state_id'"))) {
    run_or_stop($con, "ALTER TABLE `faq_meta` ADD KEY `faq_meta_state_id` (`state_id`)");
    echo "Added index faq_meta_state_id\n";
}

$default = array(
    'tabs' => mysqli_fetch_assoc(mysqli_query($con, "SELECT * FROM `tenderdetail_page_meta_content` WHERE `type` = 'state_page' LIMIT 1")),
    'faqs' => mysqli_fetch_all(mysqli_query($con, "SELECT * FROM `faq_meta` WHERE `type` = 'state_page' ORDER BY `id`"), MYSQLI_ASSOC),
);
if (!$default['tabs']) {
    exit("No shared 'state_page' content (already removed?); nothing copied\n");
}

$filled = 0;
$states = mysqli_fetch_all(mysqli_query($con, "SELECT * FROM `states` ORDER BY `id`"), MYSQLI_ASSOC);
foreach ($states as $state) {
    $has_tabs = array_filter(STATE_TAB_FIELDS, function ($field) use ($state) {
        return !is_blank_html($state[$field]);
    });
    if ($has_tabs || get_state_faqs($con, $state['id'])) {
        continue;
    }

    // Titles are plain text, descriptions are HTML
    $name = $state['name'];
    $html_name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

    $tabs = array();
    foreach (STATE_TAB_FIELDS as $field) {
        $is_html = strpos($field, 'description') !== false;
        $tabs[$field] = str_replace('(State)', $is_html ? $html_name : $name, (string) $default['tabs'][$field]);
    }
    $faqs = array();
    foreach ($default['faqs'] as $faq) {
        $faqs[] = array(
            'title' => str_replace('(State)', $name, (string) $faq['title']),
            'description' => str_replace('(State)', $html_name, (string) $faq['description']),
        );
    }

    // FAQs first: if they fail, the state is still empty and the next run retries it
    if (!replace_state_faqs($con, $state['id'], $faqs) || !update_state_tabs($con, $state['id'], $tabs)) {
        delete_state_faqs($con, $state['id']);
        fwrite(STDERR, "Failed for {$state['name']}: " . mysqli_error($con) . "\n");
        exit(1);
    }
    $filled++;
}
echo "Copied shared content to $filled state(s)\nDone\n";
