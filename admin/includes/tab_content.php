<?php
/**
 * Tab + FAQ content that belongs to one state or one department
 * (admin/states, admin/departments, api/common_content_meta_var.php).
 *
 * Tabs live in the entity's own table; FAQs live in `faq_meta`, linked by `id_column`.
 * A tab with no title, or an entity with no FAQs, is not shown on its page.
 */

// Same helper as includes/functions.php, for servers whose copy does not have it yet.
// Include functions.php before this file.
if (!function_exists('latin1_to_utf8')) {
    function latin1_to_utf8($string)
    {
        return mb_convert_encoding((string) $string, 'UTF-8', 'ISO-8859-1');
    }
}

const TAB_CONTENT_ENTITIES = array(
    'state' => array(
        'table' => 'states',
        'faq_type' => 'state_individual',
        'id_column' => 'state_id',
        'shared_type' => 'state_page', // former shared content, read by the migrations
        'placeholder' => '(State)',
    ),
    'department' => array(
        'table' => 'departments',
        'faq_type' => 'department_individual',
        'id_column' => 'department_id',
        'shared_type' => 'department_page',
        'placeholder' => '(Source)',
    ),
);

const TAB_FIELDS = array(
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
function normalize_entity_name($name)
{
    $name = str_replace(array('&amp;', '&', '-'), array(' and ', ' and ', ' '), strtolower((string) $name));
    return trim(preg_replace('/\s+/', ' ', $name));
}

// Many department names are stored in lowercase: "bhel eprocurement" => "Bhel Eprocurement"
function entity_display_name($entity, $name)
{
    $name = trim((string) $name);
    return $entity === 'department' ? ucwords($name) : $name;
}

// The state or department row for a name from a page URL, or null
function find_entity_by_name($con, $entity, $name)
{
    $key = normalize_entity_name($name);
    if ($key === '') {
        return null;
    }
    $table = TAB_CONTENT_ENTITIES[$entity]['table'];
    $result = mysqli_query($con, "SELECT * FROM `$table` ORDER BY `name`, `id`");
    $partial = null;
    $partial_rank = 3;
    while ($result && $row = mysqli_fetch_assoc($result)) {
        $row_key = normalize_entity_name($row['name']);
        if ($row_key === $key || ($entity === 'state' && normalize_entity_name($row['state_code']) === $key)) {
            return $row;
        }
        // Departments also match by part of the name, in the same order as meta_detail.php,
        // so the tabs belong to the same department as the title and content
        if ($entity === 'department' && strpos($row_key, $key) !== false) {
            $rank = strpos($row_key, $key . ' ') === 0 ? 1 : 2;
            if ($rank < $partial_rank) {
                $partial = $row;
                $partial_rank = $rank;
            }
        }
    }
    return $partial;
}

function get_entity_faqs($con, $entity, $id)
{
    $config = TAB_CONTENT_ENTITIES[$entity];
    $result = mysqli_query($con, "SELECT * FROM `faq_meta` WHERE `type` = '{$config['faq_type']}' AND `{$config['id_column']}` = " . (int) $id . " ORDER BY `id`");
    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : array();
}

// One invalid character would make json_encode() fail for the whole API response
function to_valid_utf8($text)
{
    return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
}

// API data for a state or department page; empty lists when it does not exist
function get_entity_page_content($con, $entity, $name)
{
    $row = find_entity_by_name($con, $entity, $name);
    if (!$row) {
        return array('faqs' => array(), 'meta' => array());
    }

    $placeholder = TAB_CONTENT_ENTITIES[$entity]['placeholder'];
    $display_name = entity_display_name($entity, $row['name']);
    $fill = function ($text) use ($placeholder, $display_name) {
        return to_valid_utf8(str_replace($placeholder, $display_name, (string) $text));
    };

    // Newest first, as on the other pages
    $faqs = array();
    foreach (array_reverse(get_entity_faqs($con, $entity, $row['id'])) as $faq) {
        $faqs[] = array(
            'faq_id' => $faq['id'],
            'title' => $fill($faq['title']),
            'description' => $fill($faq['description']),
        );
    }

    // Title, H1 etc. of the page come from meta_detail.php
    $meta = array('title' => '', 'description' => '', 'keywords' => '', 'h1' => '', 'content' => '');
    foreach (TAB_FIELDS as $field) {
        $meta[$field] = $fill($row[$field] ?? '');
    }
    return array('faqs' => $faqs, 'meta' => $meta);
}

function delete_entity_faqs($con, $entity, $id)
{
    $config = TAB_CONTENT_ENTITIES[$entity];
    return (bool) mysqli_query($con, "DELETE FROM `faq_meta` WHERE `type` = '{$config['faq_type']}' AND `{$config['id_column']}` = " . (int) $id);
}

// Replaces all FAQs of one state or department; on any error the old ones are kept
function replace_entity_faqs($con, $entity, $id, $faqs)
{
    $id = (int) $id;
    $type = TAB_CONTENT_ENTITIES[$entity]['faq_type'];
    $id_column = TAB_CONTENT_ENTITIES[$entity]['id_column'];
    mysqli_begin_transaction($con);
    $ok = delete_entity_faqs($con, $entity, $id);
    $stmt = $ok ? mysqli_prepare($con, "INSERT INTO `faq_meta` (`type`, `$id_column`, `title`, `description`) VALUES (?, ?, ?, ?)") : false;
    $ok = (bool) $stmt;
    foreach ($faqs as $faq) {
        if (!$ok) {
            break;
        }
        $title = $faq['title'];
        $description = $faq['description'];
        mysqli_stmt_bind_param($stmt, 'siss', $type, $id, $title, $description);
        $ok = mysqli_stmt_execute($stmt);
    }
    if (!$ok) {
        error_log("$entity FAQ save failed: " . mysqli_error($con));
        mysqli_rollback($con);
        return false;
    }
    return mysqli_commit($con);
}

function update_entity_tabs($con, $entity, $id, $tabs)
{
    $set = array();
    foreach (TAB_FIELDS as $field) {
        $value = trim((string) ($tabs[$field] ?? ''));
        $set[] = "`$field` = " . (is_blank_html($value) ? 'NULL' : "'" . mysqli_real_escape_string($con, $value) . "'");
    }
    $table = TAB_CONTENT_ENTITIES[$entity]['table'];
    return (bool) mysqli_query($con, "UPDATE `$table` SET " . implode(', ', $set) . " WHERE `id` = " . (int) $id);
}

// Saves the fields printed by includes/tab_content_fields.php
function save_entity_content($con, $entity, $id, $post)
{
    // A form without these fields (e.g. a tab opened before they existed) must not clear them
    if ((int) $id <= 0 || !isset($post['tab_title'])) {
        return true;
    }
    $faqs = array();
    foreach ((array) ($post['faq_title'] ?? array()) as $key => $title) {
        if (trim((string) $title) !== '') {
            $faqs[] = array('title' => trim($title), 'description' => (string) ($post['faq_description'][$key] ?? ''));
        }
    }
    $tabs_saved = update_entity_tabs($con, $entity, $id, $post);
    $faqs_saved = replace_entity_faqs($con, $entity, $id, $faqs);
    return $tabs_saved && $faqs_saved;
}

//---------- Used by the migrations ----------//

// Adds the columns, then copies the shared content into every row that has none of its own
function migrate_add_entity_content($con, $entity)
{
    $config = TAB_CONTENT_ENTITIES[$entity];
    $table = $config['table'];
    $id_column = $config['id_column'];
    $run = function ($sql) use ($con) {
        if (!mysqli_query($con, $sql)) {
            fwrite(STDERR, mysqli_error($con) . "\n");
            exit(1);
        }
    };

    $after = 'content';
    foreach (TAB_FIELDS as $field) {
        if (!mysqli_num_rows(mysqli_query($con, "SHOW COLUMNS FROM `$table` LIKE '$field'"))) {
            $type = strpos($field, 'description') !== false ? 'MEDIUMTEXT' : ($field === 'faq_main_title' ? 'VARCHAR(255)' : 'VARCHAR(500)');
            $run("ALTER TABLE `$table` ADD `$field` $type NULL DEFAULT NULL AFTER `$after`");
            echo "Added column $table.$field\n";
        }
        $after = $field;
    }
    if (!mysqli_num_rows(mysqli_query($con, "SHOW COLUMNS FROM `faq_meta` LIKE '$id_column'"))) {
        $run("ALTER TABLE `faq_meta` ADD `$id_column` INT NULL DEFAULT NULL AFTER `type`");
        echo "Added column faq_meta.$id_column\n";
    }
    if (!mysqli_num_rows(mysqli_query($con, "SHOW INDEX FROM `faq_meta` WHERE Key_name = 'faq_meta_$id_column'"))) {
        $run("ALTER TABLE `faq_meta` ADD KEY `faq_meta_$id_column` (`$id_column`)");
        echo "Added index faq_meta_$id_column\n";
    }

    $shared_tabs = mysqli_fetch_assoc(mysqli_query($con, "SELECT * FROM `tenderdetail_page_meta_content` WHERE `type` = '{$config['shared_type']}' LIMIT 1"));
    $shared_faqs = mysqli_fetch_all(mysqli_query($con, "SELECT * FROM `faq_meta` WHERE `type` = '{$config['shared_type']}' ORDER BY `id`"), MYSQLI_ASSOC);
    if (!$shared_tabs) {
        exit("No shared '{$config['shared_type']}' content (already removed?); nothing copied\n");
    }

    $filled = 0;
    foreach (mysqli_fetch_all(mysqli_query($con, "SELECT * FROM `$table` ORDER BY `id`"), MYSQLI_ASSOC) as $row) {
        $has_tabs = array_filter(TAB_FIELDS, function ($field) use ($row) {
            return !is_blank_html($row[$field]);
        });
        if ($has_tabs || get_entity_faqs($con, $entity, $row['id'])) {
            continue;
        }

        // Titles are plain text, descriptions are HTML
        $name = entity_display_name($entity, $row['name']);
        $html_name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $tabs = array();
        foreach (TAB_FIELDS as $field) {
            $is_html = strpos($field, 'description') !== false;
            $tabs[$field] = str_replace($config['placeholder'], $is_html ? $html_name : $name, (string) $shared_tabs[$field]);
        }
        $faqs = array();
        foreach ($shared_faqs as $faq) {
            $faqs[] = array(
                'title' => str_replace($config['placeholder'], $name, (string) $faq['title']),
                'description' => str_replace($config['placeholder'], $html_name, (string) $faq['description']),
            );
        }

        // FAQs first: if they fail, the row is still empty and the next run retries it
        if (!replace_entity_faqs($con, $entity, $row['id'], $faqs) || !update_entity_tabs($con, $entity, $row['id'], $tabs)) {
            delete_entity_faqs($con, $entity, $row['id']);
            fwrite(STDERR, "Failed for {$row['name']}: " . mysqli_error($con) . "\n");
            exit(1);
        }
        $filled++;
    }
    echo "Copied shared content to $filled $entity(s)\nDone\n";
}

// Deletes the shared content, unless no state/department has its own copy yet
function migrate_remove_shared_content($con, $entity)
{
    $config = TAB_CONTENT_ENTITIES[$entity];
    $id_column = $config['id_column'];
    $copied = 0;
    if (mysqli_num_rows(mysqli_query($con, "SHOW COLUMNS FROM `faq_meta` LIKE '$id_column'"))) {
        $copied = (int) mysqli_fetch_row(mysqli_query($con, "SELECT COUNT(DISTINCT `$id_column`) FROM `faq_meta` WHERE `type` = '{$config['faq_type']}'"))[0];
    }
    if (!$copied) {
        fwrite(STDERR, "No $entity has its own FAQs yet. Run add_{$entity}_tab_content.php first. Nothing deleted.\n");
        exit(1);
    }
    foreach (array('faq_meta', 'tenderdetail_page_meta_content') as $table) {
        if (!mysqli_query($con, "DELETE FROM `$table` WHERE `type` = '{$config['shared_type']}'")) {
            fwrite(STDERR, mysqli_error($con) . "\n");
            exit(1);
        }
        echo "$table: " . mysqli_affected_rows($con) . " shared row(s) deleted\n";
    }
    echo "$copied $entity(s) keep their own content\nDone\n";
}
