<?php
/**
 * Template: card-quicklink.php
 * Purpose: Short-cut to various admin pages.
 */
if (!defined('ABSPATH')) exit;

$config = $this->session->get_config();
$quick_links = $config['quick_links'];
$winter_form_id = (int) $config['winter_booking']['form_id'];
$summer_form_id = (int) $config['summer_booking']['form_id'];
?>

<div class="settings-card">
    <h2>Quick Links</h2>
    <ul style="list-style-type: disc; padding-left: 22px; margin-bottom: 12px;">
        <li><a href="<?php echo esc_url($quick_links['blocked_rooms']); ?>" target="_blank">Blocked Rooms</a></li>
        <li><a href="/wp-admin/upload.php" target="_blank">Media Library</a></li>
        <li><a href="/wp-admin/admin.php?page=gravityformscoupons" target="_blank">Coupon Management</a></li>
    </ul>

    <h3 style="margin-bottom:8px; color:#325090;">Winter</h3>
    <ul style="list-style-type: disc; padding-left: 22px; margin-bottom: 12px;">
        <li><a href="<?php echo esc_url($quick_links['winter_rooms']); ?>" target="_blank">Booked Winter Rooms</a></li>
        <li><a href="<?php echo esc_url($quick_links['winter_booking']); ?>" target="_blank">Booking a Winter room</a></li>
        <li><a href="/wp-admin/admin.php?page=gf_edit_forms&view=settings&subview=confirmation&id=<?php echo esc_attr($winter_form_id); ?>" target="_blank">Confirmation Message</a></li>
        <li><a href="/wp-admin/admin.php?page=gf_edit_forms&view=settings&subview=notification&id=<?php echo esc_attr($winter_form_id); ?>" target="_blank">Notification Email</a></li>
    </ul>

    <h3 style="margin-bottom:8px; color:#325090;">Summer</h3>
    <ul style="list-style-type: disc; padding-left: 22px;">
        <li><a href="<?php echo esc_url($quick_links['summer_rooms']); ?>" target="_blank">Booked Summer Rooms</a></li>
        <li><a href="<?php echo esc_url($quick_links['summer_booking']); ?>" target="_blank">Booking a Summer room</a></li>
        <li><a href="/wp-admin/admin.php?page=gf_edit_forms&view=settings&subview=confirmation&id=<?php echo esc_attr($summer_form_id); ?>" target="_blank">Confirmation Message</a></li>
        <li><a href="/wp-admin/admin.php?page=gf_edit_forms&view=settings&subview=notification&id=<?php echo esc_attr($summer_form_id); ?>" target="_blank">Notification Email</a></li>
    </ul>
</div>


