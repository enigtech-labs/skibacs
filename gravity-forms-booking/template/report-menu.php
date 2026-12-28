<?php
// Prevent direct access to this file
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="menu-container">
    <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
        <?php wp_nonce_field($this->action, $this->nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>">

        <table class="form-table">
            <tr valign="top" style="display:none;">
                <th scope="row">Lodge</th>
                <td>
                    <?php
                    $lodge_ids = isset($lodge_id) ? array_map('trim', explode(',', $lodge_id)) : ['99', '100'];
                    ?>
                    <label style="margin-right:16px;">
                        <input type="checkbox" name="lodge_ids[]" value="99" <?php checked(in_array('99', $lodge_ids)); ?> />
                        Winter Lodge
                    </label>
                    <label>
                        <input type="checkbox" name="lodge_ids[]" value="100" <?php checked(in_array('100', $lodge_ids)); ?> />
                        Summer Lodge
                    </label>
                    <p class="description" id="lodge-checkbox-error" style="color:#d63638;display:none;">Please select at least one lodge.</p>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row">Start Date</th>
                <td><input type="date" id="start_date" name="start_date" value="<?php echo esc_attr($start_date); ?>" required></td>
            </tr>
            <tr valign="top">
                <th scope="row">End Date</th>
                <td><input type="date" id="end_date" name="end_date" value="<?php echo esc_attr($end_date); ?>" required></td>
            </tr>
        </table>

        <br />

        <?php foreach ($reports as $key => $meta): ?>
        <input type="submit" name="display_<?php echo esc_attr($meta['slug']); ?>" class="button-secondary" value="<?php echo esc_attr($meta['button_title']); ?>" />
        <?php endforeach; ?>

        <input type="hidden" name="lodge_id" id="lodge_id_combined" value="" />

        <input type="submit" id="email" name="email" style="display: none;" value="Email" />
        <input type="hidden" id="email_recipient" name="email_recipient" />
        <input type="hidden" id="email_subject" name="email_subject" />
        <input type="hidden" id="email_content" name="email_content" />
    </form>
</div>

<script>
jQuery(document).ready(function ($) {
    var $form = $('.menu-container form');
    var $checkboxes = $form.find('input[name="lodge_ids[]"]');
    var $hidden = $form.find('#lodge_id_combined');
    var $error = $form.find('#lodge-checkbox-error');

    $form.on('submit', function (e) {
        var selected = $checkboxes.filter(':checked').map(function () { return this.value; }).get();
        if (selected.length === 0) {
            $error.show();
            e.preventDefault();
            return false;
        }
        $error.hide();
        $hidden.val(selected.join(','));
    });

    $checkboxes.on('change', function () {
        if ($checkboxes.filter(':checked').length > 0) {
            $error.hide();
        }
    });
});
</script>
