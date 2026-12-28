<?php
/**
 * Template: card-limit.php
 * Purpose: Admin interface for editing lesson capacity limits.
 *
 * Expected variables:
 *   @var \skibacs\core\Session $session
 */

if (!defined('ABSPATH')) exit;

$session = $this->session;
$pricing = $session->pricing;
$action  = $this->get_action();
$nounce  = $this->get_nounce();

// --------------------------------------------------------
// Load enrolled count from LessonInventoryCalculator
// --------------------------------------------------------
$calculator = $session->get_inventory_calculator();
$fc = $session->fields;
$remaining_data = $calculator->calculate_remaining_capacity($fc);
// Example: [ 'adult - alpine skiing - friday nights' => ['limit'=>40,'used'=>12,'remaining'=>28] ]
?>

<div class="settings-card">
    <form id="limitForm" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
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
                        <th colspan="5">
                            <?php echo esc_html($group['label'] ?? ucfirst($group_key)); ?>
                        </th>
                    </tr>
                    <tr class="table-head">
                        <th>Lesson</th>
                        <th style="text-align:center;">New<br>Limit</th>
                        <th style="text-align:center;">Enrolled</th>
                        <th style="text-align:center;">Current<br>Limit</th>
                        <th style="text-align:center;">&nbsp;</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($group['choices'] as $lesson_name => $lesson): ?>
                        <?php
                        $current_limit = (int)($lesson['limit'] ?? 0);
                        $key_lower = strtolower("$group_key - $lesson_name");
                        $used = $remaining_data[$key_lower]['used'] ?? 0;
                        $remaining = $current_limit - $used;

                        // Color coding logic
                        $color = '';
                        if ($used > $current_limit) {
                            $color = '#cc0000'; // 🔴 over limit
                        } elseif ($current_limit > 0 && (
                            $remaining <= 1 ||
                            ($remaining <= 3 && $remaining <= ($current_limit * 0.1))
                        )) {
                            $color = '#b8860b'; // 🟠 near capacity
                        }
                        ?>
                        <tr>
                            <td class="lesson-name-cell" style="width:45%;">
                                <?php echo esc_html($lesson['label'] ?? $lesson_name); ?>
                            </td>

                            <td style="width:20%;">
                                <input type="number"
                                       name="limit[<?php echo esc_attr($group_key); ?>][<?php echo esc_attr($lesson_name); ?>]"
                                       value="<?php echo esc_attr($current_limit); ?>"
                                       min="0"
                                       class="limit-input"
                                       data-current="<?php echo esc_attr($current_limit); ?>">
                            </td>

                            <td style="width:15%;">
                                <span class="enrolled-count"
                                      style="<?php echo $color ? 'color:' . esc_attr($color) . '; font-weight:bold;' : ''; ?>">
                                    <?php echo esc_html($used); ?>
                                </span>
                            </td>

                            <td style="width:15%; text-align:center;">
                                <span class="current-limit"><?php echo esc_html($current_limit); ?></span>
                            </td>

                            <td style="width:5%; text-align:center;">
                                <span class="reset-icon dashicons dashicons-undo"
                                      title="Revert to current limit (<?php echo esc_attr($current_limit); ?>)"
                                      data-current="<?php echo esc_attr($current_limit); ?>">
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>

        <div class="settings-btn-row">
            <button type="submit" name="save_limits" class="button button-primary">
                <span class="dashicons dashicons-yes" style="margin-right:4px;vertical-align:middle;"></span>
                Save Limits
            </button>

            <button type="button" id="cancelChanges" class="button button-secondary">
                <span class="dashicons dashicons-no" style="margin-right:4px;vertical-align:middle;"></span>
                Cancel
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('limitForm');
    const inputs = document.querySelectorAll('.limit-input');
    const cancelBtn = document.getElementById('cancelChanges');
    let isEdited = false;

    const beforeUnloadHandler = (e) => {
        if (isEdited) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes. Are you sure you want to leave this page?';
        }
    };

    inputs.forEach(input => {
        const savedVal = parseInt(input.dataset.current, 10);
        const resetIcon = input.closest('tr').querySelector('.reset-icon');

        const updateVisual = () => {
            const newVal = parseInt(input.value, 10);
            const isDiff = newVal !== savedVal;
            input.classList.toggle('edited', isDiff);
            resetIcon.style.display = isDiff ? 'inline-block' : 'none';
            resetIcon.title = 'Revert to current limit (' + savedVal + ')';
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
        updateVisual();
    });

    cancelBtn.addEventListener('click', () => {
        if (isEdited && !confirm('You have unsaved changes. Do you really want to cancel?')) return;
        inputs.forEach(input => {
            input.value = input.dataset.current;
            input.dispatchEvent(new Event('input'));
        });
        isEdited = false;
    });

    window.addEventListener('beforeunload', beforeUnloadHandler);

    form.addEventListener('submit', () => {
        window.removeEventListener('beforeunload', beforeUnloadHandler);
        isEdited = false;
    });
});
</script>
