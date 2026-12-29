
<?php
/**
 * Template: card-quicklist.php
 * Purpose: Short-cut to various admin pages.
 *
 * Expected variables:
 *   None
 */

if (!defined('ABSPATH')) exit;

$session = $this->session;
$form_id = $session->form_id;
$config  = $session->config['group-lesson-registration'] ?? [];

// Find the registration page by its own name, because its parent page differs
// between sites. The usual address is the fallback, so the link never disappears.
$registration_slug = 'general-group-lesson-registration';
$registration_page = get_posts([
    'post_type'        => 'page',
    'name'             => $registration_slug,
    'post_status'      => 'publish',
    'posts_per_page'   => 1,
    'fields'           => 'ids',
    'suppress_filters' => false,
]);
$registration_url  = empty($registration_page) ? '' : (string) get_permalink($registration_page[0]);
if ($registration_url === '') {
    $registration_url = '/lesson/' . $registration_slug . '/';
}
?>


<div class="settings-card">
    <h2>Quick Links</h2>
    <ul style="list-style-type: disc; padding-left: 22px; margin-bottom: 12px;">
        <li><a href="<?php echo esc_url($registration_url); ?>" target="_blank">Register Group Class</a></li>
        <li><a href="/wp-admin/admin.php?page=gf_entries&id=<?php echo esc_attr($form_id); ?>" target="_blank">Registration Entries</a></li>
        <li><a href="<?php echo esc_url(admin_url('admin.php?page=gf_edit_forms&id=' . absint($form_id))); ?>" target="_blank">Registration Form</a></li>
        <li><a href="/wp-admin/admin.php?page=lr-registration" target="_blank">Registrations</a></li>
        <li><a href="/wp-admin/admin.php?page=lr-lesson-admin&tab=advanced_admin" target="_blank">Advanced Admin</a></li>
        <li><a href="/wp-admin/admin.php?page=lr-report" target="_blank">Report</a></li>
        <?php if (!empty($config['dev_mode'])): ?>
        <li><a href="/wp-admin/admin.php?page=lr-devtools" target="_blank">Dev Tools</a></li>
        <?php endif; ?>
    </ul>
</div>



