<?php
/**
 * Template: card-lesson-name.php
 * Purpose: Admin UI to edit lesson display names (labels) for each lesson.
 *
 * Expected variables:
 *   @var \skibacs\core\Session $session
 */

if (!defined('ABSPATH')) exit;

$session = $this->session;
$pricing = $session->pricing;
$action  = $this->get_action();
$nounce  = $this->get_nounce();
?>

<div class="settings-card">
    <form id="labelForm" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field($action, $nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">

        <?php foreach (['adult', 'youth', 'jetsters'] as $group_key): ?>
            <?php
            if (empty($pricing[$group_key]['choices'])) continue;
            $group = $pricing[$group_key];
            ?>
            <table class="settings-table" style="margin-top:24px;">
                <thead>
                    <tr class="group-table-head">
                        <th colspan="3">
                            <?php echo esc_html($group['label'] ?? ucfirst($group_key)); ?>
                        </th>
                    </tr>
                    <tr class="table-head">
                        <th>Lesson Key</th>
                        <th>Display Name (Label)</th>
                        <th style="text-align:center;">&nbsp;</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($group['choices'] as $lesson_name => $lesson): ?>
                        <?php $current_label = $lesson['label'] ?? $lesson_name; ?>
                        <tr>
                            <td class="lesson-name-cell" style="width:45%;">
                                <?php echo esc_html($lesson_name); ?>
                            </td>

                            <td style="width:50%;">
                                <input type="text"
                                       name="lesson_label[<?php echo esc_attr($group_key); ?>][<?php echo esc_attr($lesson_name); ?>]"
                                       value="<?php echo esc_attr($current_label); ?>"
                                       class="label-input"
                                       data-current="<?php echo esc_attr($current_label); ?>">
                            </td>

                            <td style="width:5%; text-align:center;">
                                <span class="reset-icon dashicons dashicons-undo"
                                      title="Revert to saved name (<?php echo esc_attr($current_label); ?>)"
                                      data-current="<?php echo esc_attr($current_label); ?>">
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>

        <div class="settings-btn-row">
            <button type="submit" name="save_lesson_name" class="button button-primary">
                <span class="dashicons dashicons-yes" style="margin-right:4px;vertical-align:middle;"></span>
                Save Lesson Names
            </button>

            <button type="button" id="cancelLabels" class="button button-secondary">
                <span class="dashicons dashicons-no" style="margin-right:4px;vertical-align:middle;"></span>
                Cancel
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('labelForm');
    const inputs = document.querySelectorAll('.label-input');
    const cancelBtn = document.getElementById('cancelLabels');
    let isEdited = false;

    const beforeUnloadHandler = (e) => {
        if (isEdited) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes. Are you sure you want to leave this page?';
        }
    };

    // Watch input changes and show reset icon
    inputs.forEach(input => {
        const savedVal = input.dataset.current;
        const resetIcon = input.closest('tr').querySelector('.reset-icon');

        const updateVisual = () => {
            const newVal = input.value.trim();
            const isDiff = newVal !== savedVal.trim();
            input.classList.toggle('edited', isDiff);
            resetIcon.style.display = isDiff ? 'inline-block' : 'none';
            resetIcon.title = 'Revert to saved name (' + savedVal + ')';
            if (isDiff) isEdited = true;
        };

        if (resetIcon) {
            resetIcon.addEventListener('mouseenter', () => resetIcon.style.opacity = '1');
            resetIcon.addEventListener('mouseleave', () => resetIcon.style.opacity = '0.7');
            resetIcon.addEventListener('click', () => {
                input.value = savedVal;
                updateVisual();
            });
        }

        input.addEventListener('input', updateVisual);
        updateVisual(); // initialize state
    });

    // Cancel button restores all original values
    if (cancelBtn) {
        cancelBtn.addEventListener('click', () => {
            if (isEdited && !confirm('You have unsaved changes. Do you really want to cancel?')) return;
            inputs.forEach(i => {
                i.value = i.dataset.current;
                i.dispatchEvent(new Event('input'));
            });
            isEdited = false;
        });
    }

    window.addEventListener('beforeunload', beforeUnloadHandler);

    form.addEventListener('submit', () => {
        window.removeEventListener('beforeunload', beforeUnloadHandler);
        isEdited = false;
    });
});
</script>
