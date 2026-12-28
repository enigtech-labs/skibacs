<?php
/**
 * Template: advanced-admin.php
 *
 * Expected variables:
 *   @var \skibacs\coaching\core\Session $session
 */

if (!defined('ABSPATH')) {
    exit;
}

$session = $this->session;
$form_id = (int)($session->form_id ?? 0);

$action = $this->get_action();
$nounce = $this->get_nounce();
?>

<div class="settings-card">

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field($action, $nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">

        <table class="settings-table" style="margin-top:8px;">
            <thead>
                <tr class="group-table-head">
                    <th colspan="2">Advanced Admin</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="width:30%; text-align:left;"><strong>Form ID</strong></td>
                    <td style="text-align:left;">
                        <input type="number"
                               name="form_id"
                               value="<?php echo esc_attr($form_id); ?>"
                               min="0"
                               style="width:100px;">
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="settings-btn-row">
            <button type="submit" name="save_form_id" class="button button-primary">
                <span class="dashicons dashicons-yes" style="margin-right:4px;vertical-align:middle;"></span>
                Save
            </button>

            <button type="button" onclick="window.location.reload();" class="button button-secondary">
                <span class="dashicons dashicons-no" style="margin-right:4px;vertical-align:middle;"></span>
                Cancel
            </button>
        </div>
    </form>

</div>
