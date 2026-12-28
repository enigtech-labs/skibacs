<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="core-report-filters">
    <input type="hidden" name="page" value="<?php echo esc_attr($page_slug); ?>">
    <input type="hidden" name="view" value="<?php echo esc_attr($active_report_view); ?>">
    <label for="start_date"><?php echo esc_html(__('Start Date', $text_domain)); ?></label>
    <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr($start_date); ?>" required>
    <label for="end_date"><?php echo esc_html(__('End Date', $text_domain)); ?></label>
    <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr($end_date); ?>" required>
    <button type="submit" class="button"><?php echo esc_html(__('Show', $text_domain)); ?></button>
</form>
