<?php if (!defined('ABSPATH')) exit; ?>

<div class="wrap">
    <h1><?php echo esc_html($this->get_list_title()); ?></h1>

    <!-- Search Form -->
    <?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Search form uses GET, nonce not needed for read-only. ?>
    <form method="get" action="">
        <input type="hidden" name="page" value="<?php echo esc_attr($this->get_slug()); ?>">
        <input type="text" name="search" value="<?php echo esc_attr(isset($_GET['search']) ? sanitize_text_field(wp_unslash($_GET['search'])) : ''); ?>"
            placeholder="<?php echo esc_attr($this->get_search_placeholder()); ?>">
        <button type="submit" class="button" title="Click to search for entries">🔍</button>
        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=' . $this->get_slug())); ?>"
            title="Click to reset search criteria and show all entries">❌</a>
    </form>
    <?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

    <!-- Entries Table -->
    <form id="entries-form" method="post" action="<?php echo admin_url('admin-post.php'); ?>">
        <?php wp_nonce_field($this->action, $this->nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>">
        <?php // phpcs:disable WordPress.Security.ValidatedSanitizedInput -- REQUEST_URI used in esc_url context. ?>
        <input type="hidden" name="redirect_url" value="<?php echo esc_url($_SERVER['REQUEST_URI']); ?>">
        <?php // phpcs:enable WordPress.Security.ValidatedSanitizedInput ?>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width: 1%;"><input type="checkbox" id="select-all"></th>
                    <?php foreach ($fields as $fname => $field): ?>
                        <th><?php echo esc_html($field['label']); ?></th>
                    <?php endforeach; ?>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($entries)): ?>
                    <?php foreach ($entries as $entry): ?>
                        <?php $entry_id = intval($entry['id'] ?? 0); ?>
                        <tr>
                            <td><input type="checkbox" name="entry_ids[]" value="<?php echo esc_attr($entry_id); ?>"></td>

                            <?php foreach ($fields as $fname => $field): ?>
                                <td><?php $this->render_field_value($fname, $field, $entry, $fid_map); ?></td>
                            <?php endforeach; ?>

                            <td><?php $this->render_row_actions($entry, $entry_id, $fields); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?php echo count($fields) + 2; ?>">No results found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="entry-management-actions">
            <?php $this->render_list_footer_actions(); ?>
        </div>
    </form>

    <!-- Pagination -->
    <div class="tablenav">
        <div class="tablenav-pages">
            <?php if ($current_page > 1): ?>
                <a class="prev-page button" href="<?php echo esc_url(add_query_arg('paged', $current_page - 1)); ?>">←
                    Previous</a>
            <?php endif; ?>

            <span class="paging-text">Page <?php echo esc_html($current_page); ?> of
                <?php echo esc_html($total_pages); ?></span>

            <?php if ($current_page < $total_pages): ?>
                <a class="next-page button" href="<?php echo esc_url(add_query_arg('paged', $current_page + 1)); ?>">Next
                    →</a>
            <?php endif; ?>
        </div>
    </div>
</div>
