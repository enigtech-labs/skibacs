<?php if (!defined('ABSPATH')) exit; ?>

<div class="wrap">
    <h1><?php echo esc_html($this->get_edit_title()); ?></h1>

    <form id="entries-form" method="post" action="<?php echo admin_url('admin-post.php'); ?>">
        <?php wp_nonce_field($this->action, $this->nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>">
        <input type="hidden" name="entry_id" value="<?php echo esc_attr($entry['id']); ?>">

        <table class="form-table">
            <?php foreach ($fields as $fname => $field): ?>
                <tr>
                    <th><label><?php echo esc_html($field['label']); ?>:</label></th>
                    <td>
                        <input type="text"
                               name="<?php echo esc_attr($fname);?>"
                               value="<?php echo esc_attr(rgar($entry,$field['fid']));?>">
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>

        <p>
            <button type="submit" name="submit_action" class="button button-primary" value="save">Save</button>
            <a href="<?php echo esc_url(admin_url('admin.php?page=' . $this->get_slug())); ?>" class="button">Cancel</a>
        </p>
    </form>
</div>
