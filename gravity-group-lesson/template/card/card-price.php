<?php
/**
 * Template: card-price.php
 * Purpose: Admin UI to view/edit lesson pricing for member, guest, and instructor.
 *
 * Expected variables:
 *   @var \skibacs\core\Session $session
 */

if (!defined('ABSPATH')) {
    exit;
}

$session = $this->session;
$pricing = $session->pricing;
$action  = $this->get_action();
$nounce  = $this->get_nounce();

$has_backup = method_exists($session, 'has_pricing_backup')
    ? (bool) $session->has_pricing_backup()
    : false;
?>

<div class="settings-card" style="position:relative;">
    <?php if (isset($_GET['edit_prices'])): ?>
        <!-- ====== EDIT MODE ====== -->
        <form id="priceForm" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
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
                            <th colspan="4">
                                <?php echo esc_html($group['label'] ?? ucfirst($group_key)); ?>
                            </th>
                        </tr>
                        <tr class="table-head">
                            <th>Lesson</th>
                            <th style="text-align:center;">Member</th>
                            <th style="text-align:center;">Guest</th>
                            <th style="text-align:center;">Instructor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($group['choices'] as $lesson_name => $lesson): ?>
                            <tr>
                                <td class="lesson-name-cell" style="width:45%;">
                                    <?php echo esc_html($lesson['label'] ?? $lesson_name); ?>
                                </td>

                                <?php foreach (['member', 'guest', 'instructor'] as $tier): ?>
                                    <?php $current_price = (float)($lesson[$tier] ?? 0); ?>
                                    <td style="width:18%;">
                                        <input type="number" step="0.01" min="0"
                                               name="price[<?php echo esc_attr($group_key); ?>][<?php echo esc_attr($lesson_name); ?>][<?php echo esc_attr($tier); ?>]"
                                               value="<?php echo esc_attr($current_price); ?>"
                                               class="price-input"
                                               data-current="<?php echo esc_attr($current_price); ?>">
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>

            <div class="settings-btn-row">
                <button type="submit" name="save_prices" class="button button-primary settings-btn-small">Save</button>
                <a href="<?php echo esc_url(remove_query_arg('edit_prices')); ?>" id="cancelPrices" class="button button-secondary settings-btn-small">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <!-- ====== READ-ONLY VIEW ====== -->
        <?php foreach (['adult', 'youth', 'jetsters'] as $group_key): ?>
            <?php
            if (empty($pricing[$group_key]['choices'])) continue;
            $group = $pricing[$group_key];
            ?>
            <table class="settings-table" style="margin-top:24px;">
                <thead>
                    <tr class="group-table-head">
                        <th colspan="4">
                            <?php echo esc_html($group['label'] ?? ucfirst($group_key)); ?>
                        </th>
                    </tr>
                    <tr class="table-head">
                        <th>Lesson</th>
                        <th style="text-align:center;">Member</th>
                        <th style="text-align:center;">Guest</th>
                        <th style="text-align:center;">Instructor</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($group['choices'] as $lesson_name => $lesson): ?>
                        <tr>
                            <td class="lesson-name-cell" style="width:45%;">
                                <?php echo esc_html($lesson['label'] ?? $lesson_name); ?>
                            </td>

                            <?php foreach (['member', 'guest', 'instructor'] as $tier): ?>
                                <?php $current_price = (float)($lesson[$tier] ?? 0); ?>
                                <td style="width:18%;text-align:center;">
                                    <?php echo esc_html(number_format($current_price, 2)); ?>
                                </td>
                            <?php endforeach; ?>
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
                <input type="hidden" name="download_pricing_json" value="1" />
            </form>

            <a href="#" class="door-edit-icon" style="position:static;" onclick="document.getElementById('pricing_json_input').click(); return false;">📤 Import</a>
            <form id="pricing-import-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" style="display:none;"
                  onsubmit="return confirm('This will replace all current pricing with the imported JSON data. Continue?');">
                <?php wp_nonce_field($action, $nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>" />
                <input type="file" id="pricing_json_input" name="pricing_json_file" accept="application/json,.json" required
                       onchange="this.closest('form').submit();" />
                <input type="hidden" name="upload_pricing_json" value="1" />
            </form>

            <?php if ($has_backup): ?>
            <a href="#" class="door-edit-icon" style="position:static;color:#b32d2e;" onclick="if(confirm('Revert pricing to the state before the last import. Continue?')){this.nextElementSibling.submit();} return false;">&#8634; Revert</a>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
                <?php wp_nonce_field($action, $nounce); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>" />
                <input type="hidden" name="revert_pricing_json" value="1" />
            </form>
            <?php endif; ?>

            <a href="<?php echo esc_url(add_query_arg('edit_prices', 1, remove_query_arg(['success', 'error']))); ?>" class="door-edit-icon" title="Edit" style="position:static;">&#9998; Edit</a>
        </div>
    <?php endif; ?>
</div>

<?php if (isset($_GET['edit_prices'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('priceForm');
    var inputs = document.querySelectorAll('.price-input');
    var cancelBtn = document.getElementById('cancelPrices');
    var isEdited = false;

    var beforeUnloadHandler = function(e) {
        if (isEdited) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes. Are you sure you want to leave this page?';
        }
    };

    inputs.forEach(function(input) {
        var savedVal = parseFloat(input.dataset.current);
        input.addEventListener('input', function() {
            var newVal = parseFloat(input.value);
            var changed = newVal !== savedVal;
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
