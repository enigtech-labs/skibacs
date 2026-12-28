<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<h1><?php echo esc_html($title); ?></h1>
<?php if ($start_date !== null && $end_date !== null) : ?>
    <p><?php echo esc_html($start_date . ' - ' . $end_date); ?></p>
<?php endif; ?>
<?php include __DIR__ . '/report-table-content.php'; ?>
