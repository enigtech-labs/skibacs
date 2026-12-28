<?php
/**
 * Report Viewer Template
 *    @var array $report_metadata
 */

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
            <tr valign="top">
                <th scope="row">Start Date</th>
                <td><input type="date" id="start_date" name="start_date"
                           value="<?php echo esc_attr($start_date ?: gmdate('Y-m-d', strtotime('-1 month'))); ?>" required></td>
            </tr>
            <tr valign="top">
                <th scope="row">End Date</th>
                <td><input type="date" id="end_date" name="end_date"
                           value="<?php echo esc_attr($end_date ?: gmdate('Y-m-d', strtotime('+1 day'))); ?>" required></td>
            </tr>
        </table>

        <br />

        <?php foreach ($report_metadata as $meta): ?>
            <?php $button_name = 'display_' . $meta['slug']; ?>
            <input type="submit"
                   name="<?php echo esc_attr($button_name); ?>"
                   class="button-secondary"
                   value="<?php echo esc_html($meta['button_title']); ?>" />
        <?php endforeach; ?>

        <input type="submit" id="email" name="email" style="display: none;" value="Email" />
        <input type="hidden" id="email_recipient" name="email_recipient" />
        <input type="hidden" id="email_subject" name="email_subject" />
        <input type="hidden" id="email_content" name="email_content" />
    </form>
</div>
