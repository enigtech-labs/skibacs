<?php
/**
 * Template: card-doorcode.php
 * Purpose: Door code and SMS message template management.
 */
if (!defined('ABSPATH')) exit;

require_once SLB_PLUGIN_DIR . 'include/card-setting/setting-doorcode.php';
$opts = DoorcodeSetting::get_doorcode_options();
$doorcode_enabled = $opts['doorcode_enabled'];
$current = esc_html($opts['current_door_code']);
$new_code = esc_html($opts['new_door_code']);
$eff_date = esc_html($opts['new_door_code_effective']);
$default_code = DoorcodeSetting::generate_door_code();
$default_date = DoorcodeSetting::default_effective_date();
$message_template = esc_html($opts['message_template'] ?? SLB_DEFAULT_SMS_MESSAGE);
$sms_available = LodgeRoomAdmin::is_sms_available();
?>

<div class="settings-card">
    <h2>Door Code &amp; Message Template</h2>
    <?php if (isset($_GET['edit'])): ?>
        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" enctype="multipart/form-data">
            <?php wp_nonce_field($this->action, $this->nounce); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />

            <div id="door-settings-content" class="door-settings-content">
                <table class="form-table">
                    <tr>
                        <th>
                            <label for="doorcode_enabled" style="display:flex;align-items:center;gap:6px;">
                                Daily SMS Notification
                                <span style="position:relative;display:inline-block;cursor:pointer;">
                                    <span title="When enabled, the system will automatically send SMS messages with the door code at 1:00 PM every day to guests checking in the next day.">ℹ️</span>
                                </span>
                            </label>
                        </th>
                        <td>
                            <label style="font-weight:500;display:inline-flex;align-items:center;">
                                <input type="checkbox" name="doorcode_enabled" id="doorcode_enabled"
                                    value="1" <?php if ($sms_available && (!isset($doorcode_enabled) || $doorcode_enabled)) echo 'checked'; ?> <?php if (!$sms_available) echo 'disabled'; ?> />
                                <span style="margin-left:8px;">Enabled</span>
                            </label>
                            <?php if (!$sms_available): ?>
                                <p style="color:#888;font-style:italic;margin-top:4px;">
                                    SMS is disabled because the Joy Of Text Pro plugin is not installed.
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="new_door_code">Scheduled New Door Code</label></th>
                        <td>
                            <input type="text" name="new_door_code" id="new_door_code"
                                maxlength="6" pattern="\d{6}" value="<?php echo esc_attr($new_code ?: $default_code); ?>" required />
                            <input type="date" name="new_door_code_effective" id="new_door_code_effective"
                                value="<?php echo esc_attr($eff_date ?: $default_date); ?>" required />
                        </td>
                    </tr>
                    <tr>
                        <th><label for="message_template">SMS Message Template</label></th>
                        <td class="settings-inline-edit">
                            <textarea name="message_template" id="message_template" required><?php echo esc_textarea($message_template); ?></textarea>
                            <br/>
                            <small style="color: #888; font-style: italic;">
                                &nbsp;Use <code>{door_code}</code> in your template.<br>
                                &nbsp;Example: <code><?php echo SLB_DEFAULT_SMS_MESSAGE; ?></code>
                            </small>
                        </td>
                    </tr>
                </table>
            </div>
            <!-- BUTTONS NOW BELOW THE TABLE -->
            <div class="settings-btn-row" style="margin-top:18px;">
                <button type="submit" name="save_doorcode" class="button button-primary settings-btn-small">Save</button>
                <a href="<?php echo esc_url(remove_query_arg('edit')); ?>" class="button button-secondary settings-btn-small">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <div class="door-settings-content">
            <table class="form-table">
                <tr>
                    <th>Enabled</th>
                    <td>
                        <strong style="color:#1a2538;"><?php echo ($sms_available && $doorcode_enabled) ? 'Yes' : 'No'?></strong>
                        <?php if (!$sms_available): ?>
                            <span style="color:#888;font-style:italic;margin-left:6px;">
                                (Joy Of Text Pro plugin is not installed)
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>Current Door Code</th>
                    <td><strong><?php echo $current; ?></strong></td>
                </tr>
                <tr>
                    <th>Scheduled New Door Code</th>
                    <td>
                        <?php if ($new_code): ?>
                            <strong><?php echo esc_html($new_code); ?></strong>
                            <?php if ($eff_date): ?>
                                (Effective: <span><?php echo esc_html($eff_date); ?></span>)
                            <?php endif; ?>
                        <?php else: ?>
                            <em>None</em>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>SMS Message Template</th>
                    <td>
                        <div style="white-space: pre-line;"><code><?php echo esc_html($message_template); ?></code></div>
                    </td>
                </tr>
            </table>
        </div>
        <a href="<?php echo esc_url(add_query_arg('edit', 1)); ?>" class="door-edit-icon" title="Edit">&#9998; Edit</a>
    <?php endif; ?>
</div>
