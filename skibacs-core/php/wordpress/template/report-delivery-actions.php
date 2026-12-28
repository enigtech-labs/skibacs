<?php
if (!defined('ABSPATH')) {
    exit;
}
$csv_hint = __('Export CSV (all matching records)', $text_domain);
$email_hint = __('Email report to me (all matching records)', $text_domain);
$print_hint = __('Print report', $text_domain);
$refresh_hint = __('Refresh report', $text_domain);
?>
<form method="post" action="<?php echo esc_url($delivery_url); ?>" class="core-report-actions core-report-delivery">
    <input type="hidden" name="action" value="<?php echo esc_attr($this->get_action()); ?>">
    <?php wp_nonce_field($this->get_action(), $this->get_nounce()); ?>
    <button type="submit" class="button" name="report_action" value="csv" title="<?php echo esc_attr($csv_hint); ?>" aria-label="<?php echo esc_attr($csv_hint); ?>">
        <span aria-hidden="true">&#128229;</span>
    </button>
    <button type="submit" class="button" name="report_action" value="email" title="<?php echo esc_attr($email_hint); ?>" aria-label="<?php echo esc_attr($email_hint); ?>">
        <span aria-hidden="true">&#9993;&#65039;</span>
    </button>
    <button type="button" class="button" onclick="window.print()" title="<?php echo esc_attr($print_hint); ?>" aria-label="<?php echo esc_attr($print_hint); ?>">
        <span aria-hidden="true">&#128424;&#65039;</span>
    </button>
    <a class="button" href="<?php echo esc_url($refresh_url); ?>" title="<?php echo esc_attr($refresh_hint); ?>" aria-label="<?php echo esc_attr($refresh_hint); ?>">
        <span aria-hidden="true">&#128260;</span>
    </a>
</form>
