<?php
/**
 * Template: card-pricing.php
 * Purpose: Lodge pricing settings (winter/summer).
 */
if (!defined('ABSPATH')) exit;

$pricing = LodgeRoomAdmin::get_pricing();
?>

<div class="settings-card">
    <h2>Lodge Pricing Settings</h2>
    <?php if (isset($_GET['edit_price'])): ?>
        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" enctype="multipart/form-data">
            <?php wp_nonce_field($this->action, $this->nounce); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr($this->action); ?>" />

            <table class="form-table" style="margin-bottom:0;">
                <!-- Winter Pricing Header -->
                <tr>
                    <th colspan="3" style="background: #c8daef; color: #1b3358;">Winter Pricing</th>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th></th>
                    <th>Member</th>
                    <th>Non-Member</th>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th>Adult</th>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="winter_member_adult" value="<?php echo esc_attr($pricing['winter_booking']['member']['adult']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="winter_non_member_adult" value="<?php echo esc_attr($pricing['winter_booking']['non_member']['adult']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th>Child</th>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="winter_member_child" value="<?php echo esc_attr($pricing['winter_booking']['member']['child']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="winter_non_member_child" value="<?php echo esc_attr($pricing['winter_booking']['non_member']['child']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                </tr>
                <!-- Summer Pricing Header -->
                <tr>
                    <th colspan="3" style="background: #c8daef; color: #1b3358;">Summer Pricing</th>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th></th>
                    <th>Member</th>
                    <th>Non-Member</th>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th>Adult</th>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="summer_member_adult" value="<?php echo esc_attr($pricing['summer_booking']['member']['adult']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="summer_non_member_adult" value="<?php echo esc_attr($pricing['summer_booking']['non_member']['adult']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                </tr>
                <tr style="background: #eaf2fb;">
                    <th>Child</th>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="summer_member_child" value="<?php echo esc_attr($pricing['summer_booking']['member']['child']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                    <td>
                        <span style="display:flex; align-items:center;">
                            <span style="font-weight:bold;margin-right:3px;">$</span>
                            <input type="number" min="0" name="summer_non_member_child" value="<?php echo esc_attr($pricing['summer_booking']['non_member']['child']); ?>" required style="width:70px;" />
                        </span>
                    </td>
                </tr>
            </table>
            <div class="settings-btn-row">
                <button type="submit" name="save_pricing" class="button button-primary settings-btn-small">Save</button>
                <a href="<?php echo esc_url(remove_query_arg('edit_price')); ?>" class="button button-secondary settings-btn-small">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <table class="form-table" style="margin-bottom:0;">
            <!-- Winter Pricing Header -->
            <tr>
                <th colspan="3" style="background: #c8daef; color: #1b3358;">Winter Pricing</th>
            </tr>
            <tr style="background: #eaf2fb;">
                <th></th>
                <th>Member</th>
                <th>Non-Member</th>
            </tr>
            <tr style="background: #eaf2fb;">
                <th>Adult</th>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['winter_booking']['member']['adult']); ?>
                    </span>
                </td>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['winter_booking']['non_member']['adult']); ?>
                    </span>
                </td>
            </tr>
            <tr style="background: #eaf2fb;">
                <th>Child</th>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['winter_booking']['member']['child']); ?>
                    </span>
                </td>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['winter_booking']['non_member']['child']); ?>
                    </span>
                </td>
            </tr>
            <!-- Summer Pricing Header -->
            <tr>
                <th colspan="3" style="background: #d5e4ef; color: #1b3358;">Summer Pricing</th>
            </tr>
            <tr style="background: #f3f9fd;">
                <th></th>
                <th>Member</th>
                <th>Non-Member</th>
            </tr>
            <tr style="background: #f3f9fd;">
                <th>Adult</th>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['summer_booking']['member']['adult']); ?>
                    </span>
                </td>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['summer_booking']['non_member']['adult']); ?>
                    </span>
                </td>
            </tr>
            <tr style="background: #f3f9fd;">
                <th>Child</th>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['summer_booking']['member']['child']); ?>
                    </span>
                </td>
                <td>
                    <span style="display:flex; align-items:center;">
                        <span style="font-weight:bold;margin-right:3px;">$</span>
                        <?php echo esc_html($pricing['summer_booking']['non_member']['child']); ?>
                    </span>
                </td>
            </tr>
        </table>
        <a href="<?php echo esc_url( add_query_arg('edit_price', 1, remove_query_arg(['success', 'error'])) ); ?>" class="door-edit-icon" title="Edit">&#9998; Edit</a>
    <?php endif; ?>
</div>
