<?php
if (!defined('ABSPATH')) {
    exit;
}
/* translators: 1: current page number, 2: total number of pages. */
$indicator = sprintf(__('Page %1$d of %2$d', $text_domain), $page, $total_pages);
$links = [
    [$prev_url, __('Previous page', $text_domain), "\u{2B05}\u{FE0F}"],
    [$next_url, __('Next page', $text_domain), "\u{27A1}\u{FE0F}"],
];
?>
<div class="core-report-pagination">
    <span class="core-report-summary"><?php echo esc_html($summary); ?></span>
    <nav class="core-report-page-controls" aria-label="<?php echo esc_attr(__('Report pagination', $text_domain)); ?>">
        <span class="core-report-page"><?php echo esc_html($indicator); ?></span>
        <?php foreach ($links as $link) : ?>
            <?php if ($link[0] !== null) : ?>
                <a class="button" href="<?php echo esc_url($link[0]); ?>" title="<?php echo esc_attr($link[1]); ?>" aria-label="<?php echo esc_attr($link[1]); ?>">
                    <span aria-hidden="true"><?php echo esc_html($link[2]); ?></span>
                </a>
            <?php else : ?>
                <button type="button" class="button" disabled title="<?php echo esc_attr($link[1]); ?>" aria-label="<?php echo esc_attr($link[1]); ?>">
                    <span aria-hidden="true"><?php echo esc_html($link[2]); ?></span>
                </button>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
</div>
