<?php
/**
 * Tab + FAQ fields for states/add.php and states/edit.php. Print inside the form's .row.
 * Expects $state_tabs (STATE_TAB_FIELDS => value) and $state_faqs (rows with title, description).
 * Saved by save_state_content().
 */
$esc = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', true);
};

// $faq null = blank block, used as the "Add more" template
$print_faq_block = function ($faq) use ($esc) {
?>
    <div class="state-faq-block col-xxl-12 col-md-12 mt-4">
        <div class="bg-light pt-3 pb-4 ps-3 pe-3">
            <button type="button" class="btn btn-sm btn-link text-danger p-0 state-faq-remove" title="Remove FAQ" aria-label="Remove FAQ"><i class="ri-delete-bin-5-fill"></i></button>
            <div class="row">
                <div class="col-md-6 mt-3">
                    <label class="form-label">Title :</label>
                    <input type="text" name="faq_title[]" maxlength="500" class="form-control" value="<?php echo $esc($faq['title'] ?? ''); ?>">
                </div>
                <div class="col-md-6 mt-3 state-editor">
                    <label class="form-label">Description :</label>
                    <textarea name="faq_description[]" rows="5" class="form-control"><?php echo $esc($faq['description'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>
    </div>
<?php
};
?>
<div class="col-xxl-12 col-md-12">
    <h4 class="card-title mb-1">Tab Content Section</h4>
    <p class="text-muted mb-0">Shown only on this state's page. An empty field shows the shared State Tab Meta Content. (State) is replaced by the state name.</p>
</div>
<?php foreach (array(1 => '', 2 => '2', 3 => '3', 4 => '4') as $number => $suffix) { ?>
    <div class="col-xxl-12 col-md-12">
        <div class="col-md-6">
            <label for="tab_title<?php echo $suffix; ?>" class="form-label">Tab <?php echo $number; ?> Title :</label>
            <input type="text" name="tab_title<?php echo $suffix; ?>" id="tab_title<?php echo $suffix; ?>" maxlength="500" placeholder="Enter Title" class="form-control" value="<?php echo $esc($state_tabs['tab_title' . $suffix] ?? ''); ?>">
        </div>
    </div>
    <div class="col-xxl-12 col-md-12">
        <div class="col-md-6 state-editor">
            <label for="tab_description<?php echo $suffix; ?>" class="form-label">Tab <?php echo $number; ?> Description :</label>
            <textarea rows="5" name="tab_description<?php echo $suffix; ?>" id="tab_description<?php echo $suffix; ?>" class="form-control"><?php echo $esc($state_tabs['tab_description' . $suffix] ?? ''); ?></textarea>
        </div>
    </div>
<?php } ?>

<div class="col-xxl-12 col-md-12">
    <h4 class="card-title mb-0">FAQ's Section</h4>
</div>
<div class="col-xxl-12 col-md-12">
    <div class="col-md-6">
        <label for="faq_main_title" class="form-label">FAQ Section Main Title :</label>
        <input type="text" name="faq_main_title" id="faq_main_title" maxlength="255" placeholder="Enter Title" class="form-control" value="<?php echo $esc($state_tabs['faq_main_title'] ?? ''); ?>">
    </div>
</div>
<div class="col-xxl-12 col-md-12">
    <button class="btn btn-success" id="add_state_faq" type="button">Add more</button>
    <div class="row" id="state_faq_list">
        <?php foreach ($state_faqs as $faq) {
            $print_faq_block($faq);
        } ?>
    </div>
    <template id="state_faq_template"><?php $print_faq_block(null); ?></template>
</div>

<script>
    // Runs after footer.php has loaded CKEditor
    document.addEventListener('DOMContentLoaded', function() {
        var list = document.getElementById('state_faq_list');
        var editors = new Map(); // textarea => CKEditor instance

        // CKEditor hides the textarea it replaces; if it fails to load, the textarea still works
        function initEditor(textarea) {
            ClassicEditor.create(textarea)
                .then(function(editor) {
                    editor.ui.view.editable.element.style.height = '200px';
                    editors.set(textarea, editor);
                })
                .catch(function(error) {
                    console.error(error);
                });
        }

        document.querySelectorAll('.state-editor textarea').forEach(initEditor);

        document.getElementById('add_state_faq').addEventListener('click', function() {
            var block = document.getElementById('state_faq_template').content.firstElementChild.cloneNode(true);
            list.appendChild(block);
            initEditor(block.querySelector('textarea'));
        });

        list.addEventListener('click', function(event) {
            var button = event.target.closest('.state-faq-remove');
            if (button) {
                var block = button.closest('.state-faq-block');
                editors.delete(block.querySelector('textarea'));
                block.remove();
            }
        });

        list.closest('form').addEventListener('submit', function() {
            editors.forEach(function(editor, textarea) {
                textarea.value = editor.getData();
            });
        });
    });
</script>
