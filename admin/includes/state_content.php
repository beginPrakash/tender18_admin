<?php
/**
 * Per-state tab + FAQ content (admin/states, api/common_content_meta_var.php).
 *
 * Tabs live in `states`; FAQs live in `faq_meta` with type 'state_individual' and `state_id`.
 * The shared 'state_page' content (meta-content/state-content.php) is the default for
 * new states and for any field a state leaves empty.
 */

// Same helper as includes/functions.php, for servers whose copy does not have it yet.
// Include functions.php before this file.
if (!function_exists('latin1_to_utf8')) {
    function latin1_to_utf8($string)
    {
        return mb_convert_encoding((string) $string, 'UTF-8', 'ISO-8859-1');
    }
}

const STATE_FAQ_TYPE = 'state_individual';

const STATE_TAB_FIELDS = array(
    'tab_title', 'tab_description',
    'tab_title2', 'tab_description2',
    'tab_title3', 'tab_description3',
    'tab_title4', 'tab_description4',
    'faq_main_title',
);

// True for null, whitespace, and editor markup with no text or media, e.g. "<p>&nbsp;</p>"
function is_blank_html($html)
{
    $text = html_entity_decode(strip_tags((string) $html, '<img><iframe><video><table><figure><oembed>'), ENT_QUOTES, 'UTF-8');
    return trim($text, " \t\n\r\0\x0B\u{A0}") === '';
}

// "Jammu & Kashmir", "jammu-and-kashmir" and "Jammu And Kashmir" all give the same key
function normalize_state_name($name)
{
    $name = str_replace(array('&amp;', '&', '-'), array(' and ', ' and ', ' '), strtolower((string) $name));
    return trim(preg_replace('/\s+/', ' ', $name));
}

// The `states` row whose name or state code matches exactly, or null
function find_state_by_name($con, $name)
{
    $key = normalize_state_name($name);
    if ($key === '') {
        return null;
    }
    $rows = mysqli_query($con, "SELECT `id`, `name`, `state_code` FROM `states` ORDER BY `id`");
    while ($rows && $row = mysqli_fetch_assoc($rows)) {
        if (normalize_state_name($row['name']) === $key || normalize_state_name($row['state_code']) === $key) {
            return mysqli_fetch_assoc(mysqli_query($con, "SELECT * FROM `states` WHERE `id` = " . (int) $row['id']));
        }
    }
    return null;
}

function get_state_faqs($con, $state_id)
{
    $result = mysqli_query($con, "SELECT * FROM `faq_meta` WHERE `type` = '" . STATE_FAQ_TYPE . "' AND `state_id` = " . (int) $state_id . " ORDER BY `id`");
    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : array();
}

// Shared content, with the "(State)" placeholder left in
function get_default_state_content($con)
{
    $row = mysqli_fetch_assoc(mysqli_query($con, "SELECT * FROM `tenderdetail_page_meta_content` WHERE `type` = 'state_page' LIMIT 1"));
    $faqs = mysqli_fetch_all(mysqli_query($con, "SELECT * FROM `faq_meta` WHERE `type` = 'state_page' ORDER BY `id`"), MYSQLI_ASSOC);
    return array('tabs' => $row ?: array(), 'faqs' => $faqs);
}

function delete_state_faqs($con, $state_id)
{
    return (bool) mysqli_query($con, "DELETE FROM `faq_meta` WHERE `type` = '" . STATE_FAQ_TYPE . "' AND `state_id` = " . (int) $state_id);
}

// Replaces a state's FAQs; on any error the old ones are kept
function replace_state_faqs($con, $state_id, $faqs)
{
    $state_id = (int) $state_id;
    $type = STATE_FAQ_TYPE;
    mysqli_begin_transaction($con);
    $ok = delete_state_faqs($con, $state_id);
    $stmt = $ok ? mysqli_prepare($con, "INSERT INTO `faq_meta` (`type`, `state_id`, `title`, `description`) VALUES (?, ?, ?, ?)") : false;
    $ok = (bool) $stmt;
    foreach ($faqs as $faq) {
        if (!$ok) {
            break;
        }
        $title = $faq['title'];
        $description = $faq['description'];
        mysqli_stmt_bind_param($stmt, 'siss', $type, $state_id, $title, $description);
        $ok = mysqli_stmt_execute($stmt);
    }
    if (!$ok) {
        error_log('State FAQ save failed: ' . mysqli_error($con));
        mysqli_rollback($con);
        return false;
    }
    return mysqli_commit($con);
}

function update_state_tabs($con, $state_id, $tabs)
{
    $set = array();
    foreach (STATE_TAB_FIELDS as $field) {
        $value = trim((string) ($tabs[$field] ?? ''));
        $set[] = "`$field` = " . (is_blank_html($value) ? 'NULL' : "'" . mysqli_real_escape_string($con, $value) . "'");
    }
    return (bool) mysqli_query($con, "UPDATE `states` SET " . implode(', ', $set) . " WHERE `id` = " . (int) $state_id);
}

// Saves the fields printed by includes/state_content_fields.php
function save_state_content($con, $state_id, $post)
{
    // A form without these fields (e.g. a tab opened before they existed) must not clear them
    if ((int) $state_id <= 0 || !isset($post['tab_title'])) {
        return true;
    }
    $faqs = array();
    foreach ((array) ($post['faq_title'] ?? array()) as $key => $title) {
        if (trim((string) $title) !== '') {
            $faqs[] = array('title' => trim($title), 'description' => (string) ($post['faq_description'][$key] ?? ''));
        }
    }
    $tabs_saved = update_state_tabs($con, $state_id, $post);
    $faqs_saved = replace_state_faqs($con, $state_id, $faqs);
    return $tabs_saved && $faqs_saved;
}
