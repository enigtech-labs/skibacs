<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<nav class="nav-tab-wrapper" aria-label="<?php echo esc_attr($navigation_label); ?>">
    <?php foreach ($report_views as $view_key => $view_label) : ?>
        <a href="<?php echo esc_url(add_query_arg(['page' => $page_slug, 'view' => $view_key] + $date_query, admin_url('admin.php'))); ?>"
           class="nav-tab<?php echo $active_report_view === $view_key ? ' nav-tab-active' : ''; ?>"
           <?php if ($active_report_view === $view_key) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html($view_label); ?></a>
    <?php endforeach; ?>
</nav>
