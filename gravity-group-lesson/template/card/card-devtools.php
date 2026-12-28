<?php
/**
 * Template: card-devtools.php — Reset WP options to config defaults.
 *
 * Expected scope:
 *   $this — AdminCardAbstract instance (provides get_action(), get_nounce(), session)
 */

if (!defined('ABSPATH')) {
    exit;
}

$session = $this->session;
$abbr    = $session->abbr;
$config  = $session->config['group-lesson-registration'] ?? [];

// Current option values
$opt_form_id = get_option($abbr . '_form_id', null);
$opt_pricing = get_option($session->pricing_option_name, null);

$action  = $this->get_action();
$nounce  = $this->get_nounce();
?>

<div class="settings-card">

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
          onsubmit="return confirm('This will delete all plugin WP options and revert to config file defaults. Continue?');">
        <?php wp_nonce_field($action, $nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">

        <table class="settings-table" style="margin-top:8px;">
            <thead>
                <tr class="group-table-head">
                    <th colspan="3">Plugin WP Options</th>
                </tr>
                <tr>
                    <th style="text-align:left; width:25%;">Option</th>
                    <th style="text-align:left; width:35%;">Current Value</th>
                    <th style="text-align:left; width:40%;">Config Default</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="text-align:left;"><strong><?php echo esc_html($abbr); ?>_form_id</strong></td>
                    <td style="text-align:left;">
                        <?php if ($opt_form_id !== null && $opt_form_id !== false): ?>
                            <code><?php echo esc_html($opt_form_id); ?></code>
                            <span style="color:#b32d2e;">&#x2716; overridden</span>
                        <?php else: ?>
                            <span style="color:#46b450;">&#x2714; using config default</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:left;">
                        <code><?php echo esc_html($config['default_form_id'] ?? '0'); ?></code>
                    </td>
                </tr>
                <tr>
                    <td style="text-align:left;"><strong><?php echo esc_html($session->pricing_option_name); ?></strong></td>
                    <td style="text-align:left;">
                        <?php if ($opt_pricing !== null && $opt_pricing !== false): ?>
                            <code><?php echo esc_html(is_array($opt_pricing) ? count($opt_pricing) . ' groups' : 'set'); ?></code>
                            <span style="color:#b32d2e;">&#x2716; overridden</span>
                        <?php else: ?>
                            <span style="color:#46b450;">&#x2714; using config default</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:left;">
                        <code>config default_pricing</code>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="settings-btn-row">
            <button type="submit" name="reset_all_options" class="button"
                    style="background:#b32d2e; color:#fff; border-color:#8c2021;">
                <span class="dashicons dashicons-trash" style="margin-right:4px;vertical-align:middle;"></span>
                Reset All Options to Config Defaults
            </button>
        </div>
    </form>

</div>
