<?php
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
                <th scope="row" style="vertical-align: top;">
                    <label for="time_slot" style="font-weight: 600;">Time Slot</label><br />
                    <small style="font-style: italic; color: #666;">Used in Ability & Age & Class Reports</small>
                </th>
                <td>
                    <select id="time_slot" name="time_slot">
                        <option value="">All</option>
                        <option value="Wednesday Morning">Wednesday</option>
                        <option value="Thursday Night">Thursday</option>
                        <option value="Friday Night">Friday</option>
                        <option value="Saturday Morning">Saturday Morning</option>
                        <option value="Saturday Afternoon">Saturday Afternoon</option>
                        <option value="Sunday Morning">Sunday Morning</option>
                        <option value="Sunday Afternoon">Sunday Afternoon</option>
                    </select>
                </td>
            </tr>
        </table>

        <br />

        <div class="report-buttons">
            <?php foreach ($report_metadata as $name => $meta): ?>
                <?php $button_name = 'display_' . $meta['slug']; ?>
                <input type="submit"
                       name="<?php echo esc_attr($button_name); ?>"
                       class="button-secondary"
                       value="<?php echo esc_html($meta['button_title']); ?>" />
            <?php endforeach; ?>
        </div>

        <input type="submit" id="email" name="email" style="display: none;" value="Email" />
        <input type="hidden" id="email_recipient" name="email_recipient" />
        <input type="hidden" id="email_subject" name="email_subject" />
        <input type="hidden" id="email_content" name="email_content" />
    </form>
</div>
