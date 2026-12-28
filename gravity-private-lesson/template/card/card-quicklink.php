
<?php
/**
 * Template: card-quicklink.php
 * Purpose: Short-cut to various admin pages.
 *
 * Expected variables:
 *   None
 */

if (!defined('ABSPATH')) exit;

$session = $this->session;
$form_id = $session->form_id;
$abbr    = $session->abbr;
$config  = $session->config['private-lesson-registration'] ?? [];

// Resolve the public registration page from its configured slug rather than a
// fixed path, so the link follows the site's permalink structure and page
// hierarchy. Falls back to the historical path when the page cannot be found.
$registration_slug = $config['finger_print'] ?? '';
$registration_url  = $registration_slug !== '' ? '/lesson/' . $registration_slug . '/' : '';
if ($registration_slug !== '') {
    $registration_page = get_posts([
        'post_type'        => 'page',
        'name'             => $registration_slug,
        'post_status'      => 'publish',
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'suppress_filters' => false,
    ]);
    if (!empty($registration_page)) {
        $registration_url = get_permalink($registration_page[0]);
    }
}
?>


<div class="settings-card">
    <h2>Quick Links</h2>
    <ul style="list-style-type: disc; padding-left: 22px; margin-bottom: 12px;">
        <?php if ($registration_url !== ''): ?>
        <li><a href="<?php echo esc_url($registration_url); ?>" target="_blank">Register Private Lesson Class</a></li>
        <?php endif; ?>
        <li><a href="<?php echo esc_url(admin_url('admin.php?page=gf_entries&id=' . absint($form_id))); ?>" target="_blank">Registration Entries</a></li>
        <li><a href="<?php echo esc_url(admin_url('admin.php?page=gf_edit_forms&id=' . absint($form_id))); ?>" target="_blank">Registration Form</a></li>
        <li><a href="<?php echo esc_url(admin_url('admin.php?page=' . $abbr . '-report')); ?>" target="_blank">Report</a></li>
    </ul>
</div>
