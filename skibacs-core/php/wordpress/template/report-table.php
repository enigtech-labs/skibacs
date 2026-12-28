<?php
if (!defined('ABSPATH')) {
    exit;
}

?>
<h2 id="report-title"><?php echo esc_html($title); ?></h2>
<?php if (empty($this->meta['actions_in_header'])): ?>
<div class="core-report-actions">
    <button type="button" class="button" onclick="window.print()" title="<?php echo esc_attr(__('Print report', 'default')); ?>" aria-label="<?php echo esc_attr(__('Print report', 'default')); ?>"><span aria-hidden="true">&#128424;&#65039;</span></button>
    <a class="button" href="<?php echo esc_url($refresh_url); ?>" title="<?php echo esc_attr(__('Refresh report', 'default')); ?>" aria-label="<?php echo esc_attr(__('Refresh report', 'default')); ?>"><span aria-hidden="true">&#128260;</span></a>
</div>
<?php endif; ?>
<div class="core-report-table-wrap">
    <?php include __DIR__ . '/report-table-content.php'; ?>
</div>
