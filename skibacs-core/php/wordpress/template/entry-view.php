<?php if (!defined('ABSPATH')) exit; ?>

<h1><?php echo esc_html($this->get_view_title()); ?></h1>

<table class="wp-list-table widefat fixed striped">
    <thead>
        <tr>
            <th>Field</th>
            <th>Value</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($fields as $fname => $field): ?>
            <?php $value = rgar($entry, $field['fid']); ?>
            <?php if ($value === '' || $value === null): continue; endif; ?>
            <tr>
                <th><?php echo esc_html($field['label']); ?>:</th>
                <td><?php echo esc_html($value); ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<p>
    <a href="<?php echo esc_url(admin_url('admin.php?page=' . $this->get_slug())); ?>" class="button">Back to List</a>
    <?php if ($this->is_edit_enabled()): ?>
    <a href="<?php echo esc_url(admin_url('admin.php?page=' . $this->get_slug()  . '&mode=edit&entry_id=' . esc_attr($entry['id']))); ?>" class="button button-primary">Edit</a>
    <?php endif; ?>
</p>
