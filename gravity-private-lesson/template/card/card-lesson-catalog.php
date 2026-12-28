<?php
/**
 * Template: card-lesson-catalog.php
 *
 * View / edit lesson catalog metadata with export, import, revert controls.
 * Follows the same design pattern as card-price.php in gravity-group-lesson.
 */

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\LessonCatalog;

$action = $this->get_action();
$nounce = $this->get_nounce();

$catalog = LessonCatalog::get_instance();
$lessons = $catalog->all();

// Group into 4 sections by parent select (mirrors lesson-limit UX).
$sections = [
    'priv_ski'  => ['label' => 'Private Ski',         'lessons' => []],
    'priv_sb'   => ['label' => 'Private Snowboard',   'lessons' => []],
    'multi_ski' => ['label' => 'Household Ski',       'lessons' => []],
    'multi_sb'  => ['label' => 'Household Snowboard', 'lessons' => []],
];
foreach ($lessons as $l) {
    $sel = (string) ($l['select'] ?? '');
    if (isset($sections[$sel])) {
        $sections[$sel]['lessons'][] = $l;
    }
}
foreach ($sections as &$section) {
    usort($section['lessons'], function ($a, $b) {
        return strcmp((string) $a['label'], (string) $b['label']);
    });
}
unset($section);

$sports = ['ski', 'snowboard'];
$durations = ['single-day', 'multi-day'];
$has_backup = $catalog->has_backup();
?>

<div class="settings-card" style="position:relative;">
    <?php if (isset($_GET['edit_catalog'])): ?>
        <!-- ====== EDIT MODE ====== -->
        <form id="catalogForm" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field($action, $nounce); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">

            <?php foreach ($sections as $section): ?>
                <?php if (empty($section['lessons'])) continue; ?>
                <table class="settings-table widefat" style="margin-top:24px;">
                    <thead>
                        <tr class="group-table-head">
                            <th colspan="4"><?php echo esc_html($section['label']); ?></th>
                        </tr>
                        <tr class="table-head">
                            <th>Lesson Name</th>
                            <th style="text-align:left;">Time Slot</th>
                            <th style="text-align:left;">Sport</th>
                            <th style="text-align:left;">Duration</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($section['lessons'] as $l): ?>
                            <?php $slug = esc_attr($l['slug']); ?>
                            <tr>
                                <td>
                                    <input type="text"
                                           name="lesson_row[<?php echo $slug; ?>][label]"
                                           value="<?php echo esc_attr($l['label']); ?>"
                                           class="catalog-input"
                                           data-current="<?php echo esc_attr($l['label']); ?>"
                                           style="width:100%;">
                                </td>
                                <td style="text-align:left;">
                                    <input type="text"
                                           name="lesson_row[<?php echo $slug; ?>][time_slot]"
                                           value="<?php echo esc_attr($l['time_slot']); ?>"
                                           class="catalog-input"
                                           data-current="<?php echo esc_attr($l['time_slot']); ?>"
                                           placeholder="e.g. Saturday Afternoon"
                                           style="width:100%;">
                                </td>
                                <td style="text-align:left;">
                                    <select name="lesson_row[<?php echo $slug; ?>][sport]"
                                            class="catalog-input"
                                            data-current="<?php echo esc_attr($l['sport']); ?>">
                                        <?php foreach ($sports as $opt): ?>
                                            <option value="<?php echo esc_attr($opt); ?>"
                                                <?php selected($l['sport'], $opt); ?>>
                                                <?php echo esc_html($opt); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td style="text-align:left;">
                                    <select name="lesson_row[<?php echo $slug; ?>][duration]"
                                            class="catalog-input"
                                            data-current="<?php echo esc_attr($l['duration']); ?>">
                                        <?php foreach ($durations as $opt): ?>
                                            <option value="<?php echo esc_attr($opt); ?>"
                                                <?php selected($l['duration'], $opt); ?>>
                                                <?php echo esc_html(LessonCatalog::duration_label($opt)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>

            <div class="settings-btn-row">
                <button type="submit" name="save_lesson_catalog" class="button button-primary settings-btn-small">Save</button>
                <a href="<?php echo esc_url(remove_query_arg('edit_catalog')); ?>" id="cancelCatalog" class="button button-secondary settings-btn-small">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <!-- ====== READ-ONLY VIEW ====== -->
        <?php foreach ($sections as $section): ?>
            <?php if (empty($section['lessons'])) continue; ?>
            <table class="settings-table widefat" style="margin-top:24px;">
                <thead>
                    <tr class="group-table-head">
                        <th colspan="4"><?php echo esc_html($section['label']); ?></th>
                    </tr>
                    <tr class="table-head">
                        <th>Lesson Name</th>
                        <th style="text-align:left;">Time Slot</th>
                        <th style="text-align:left;">Sport</th>
                        <th style="text-align:left;">Duration</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($section['lessons'] as $l): ?>
                        <tr>
                            <td style="text-align:left;"><?php echo esc_html($l['label']); ?></td>
                            <td style="text-align:left;"><?php echo esc_html($l['time_slot'] !== '' ? $l['time_slot'] : '—'); ?></td>
                            <td style="text-align:left;"><?php echo esc_html($l['sport']); ?></td>
                            <td style="text-align:left;"><?php echo esc_html(LessonCatalog::duration_label((string) $l['duration'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>

        <!-- Export / Import / Revert / Edit -->
        <div style="position:absolute;right:30px;bottom:14px;display:flex;gap:14px;align-items:center;">
            <a href="#" class="door-edit-icon" style="position:static;" onclick="this.nextElementSibling.submit(); return false;">💾 Export</a>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
                <?php wp_nonce_field($action, $nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>" />
                <input type="hidden" name="download_catalog_json" value="1" />
            </form>

            <a href="#" class="door-edit-icon" style="position:static;" onclick="document.getElementById('catalog_json_input').click(); return false;">📤 Import</a>
            <form id="catalog-import-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" style="display:none;"
                  onsubmit="return confirm('This will replace the entire lesson catalog with the imported JSON data. Continue?');">
                <?php wp_nonce_field($action, $nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>" />
                <input type="file" id="catalog_json_input" name="catalog_json_file" accept="application/json,.json" required
                       onchange="this.closest('form').submit();" />
                <input type="hidden" name="upload_catalog_json" value="1" />
            </form>

            <?php if ($has_backup): ?>
            <a href="#" class="door-edit-icon" style="position:static;color:#b32d2e;" onclick="if(confirm('Revert catalog to the state before the last import. Continue?')){this.nextElementSibling.submit();} return false;">&#8634; Revert</a>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
                <?php wp_nonce_field($action, $nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>" />
                <input type="hidden" name="revert_catalog_json" value="1" />
            </form>
            <?php endif; ?>

            <a href="<?php echo esc_url(add_query_arg('edit_catalog', 1, remove_query_arg(['success', 'error']))); ?>" class="door-edit-icon" title="Edit" style="position:static;">&#9998; Edit</a>
        </div>
    <?php endif; ?>
</div>

<?php if (isset($_GET['edit_catalog'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('catalogForm');
    var inputs = document.querySelectorAll('.catalog-input');
    var cancelBtn = document.getElementById('cancelCatalog');
    var isEdited = false;

    var beforeUnloadHandler = function(e) {
        if (isEdited) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes. Are you sure you want to leave this page?';
        }
    };

    inputs.forEach(function(input) {
        var savedVal = input.dataset.current;
        input.addEventListener('input', function() {
            var changed = input.value !== savedVal;
            input.classList.toggle('edited', changed);
            if (changed) isEdited = true;
        });
        input.addEventListener('change', function() {
            var changed = input.value !== savedVal;
            input.classList.toggle('edited', changed);
            if (changed) isEdited = true;
        });
    });

    if (cancelBtn) {
        cancelBtn.addEventListener('click', function(e) {
            if (isEdited && !confirm('You have unsaved changes. Do you really want to cancel?')) {
                e.preventDefault();
            }
        });
    }

    window.addEventListener('beforeunload', beforeUnloadHandler);

    form.addEventListener('submit', function() {
        window.removeEventListener('beforeunload', beforeUnloadHandler);
        isEdited = false;
    });
});
</script>
<?php endif; ?>
