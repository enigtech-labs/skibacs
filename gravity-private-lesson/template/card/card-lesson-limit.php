<?php
/**
 * Template: card-lesson-limit.php
 *
 * Edit per-lesson registration limits.
 */

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\LessonCatalog;

$action = $this->get_action();
$nounce = $this->get_nounce();
$session = $this->session;

$catalog = LessonCatalog::get_instance();
$lessons = $catalog->all();
$inventory = $session->get_inventory_calculator()->calculate_lesson_inventory($session->fields);

// Group lessons by their parent select. This produces 4 sections that
// mirror the gravity-group-lesson UX: ski/snowboard × single-day/multi-day.
$sections = [
    'priv_ski' => ['label' => 'Private Ski',         'lessons' => []],
    'priv_sb'  => ['label' => 'Private Snowboard',   'lessons' => []],
    'multi_ski'=> ['label' => 'Household Ski',       'lessons' => []],
    'multi_sb' => ['label' => 'Household Snowboard', 'lessons' => []],
];

foreach ($lessons as $l) {
    $sel = (string) ($l['select'] ?? '');
    if (!isset($sections[$sel])) {
        continue;
    }
    $sections[$sel]['lessons'][] = $l;
}

foreach ($sections as &$section) {
    usort($section['lessons'], function ($a, $b) {
        return strcmp((string) $a['label'], (string) $b['label']);
    });
}
unset($section);
?>

<div class="settings-card">
    <p class="description" style="margin-bottom:12px;">
        Each active non-waitlist registration consumes one registration slot.
        Use <strong>0</strong> for an uncapped lesson; waitlist rows are exempt.
        Existing values previously represented students, so review and re-baseline
        them after deployment.
    </p>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field($action, $nounce); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">

        <?php foreach ($sections as $select_key => $section): ?>
            <?php if (empty($section['lessons'])) continue; ?>
            <table class="settings-table widefat" style="margin-top:24px;">
                <thead>
                    <tr class="group-table-head">
                        <th colspan="5"><?php echo esc_html($section['label']); ?></th>
                    </tr>
                    <tr class="table-head">
                        <th style="text-align:left;">Lesson Name</th>
                        <th style="text-align:left;">Lesson Type</th>
                        <th style="width:130px; text-align:center;">New Limit</th>
                        <th style="width:100px; text-align:center;">Enrolled</th>
                        <th style="width:110px; text-align:center;">Current Limit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($section['lessons'] as $l): ?>
                        <?php
                        $slug = esc_attr($l['slug']);
                        $current_limit = (int) $l['limit'];
                        $inventory_key = (string) $l['select'] . '::' . (string) $l['label'];
                        $enrolled = (int) ($inventory[$inventory_key] ?? 0);
                        ?>
                        <tr>
                            <td class="lesson-name-cell" style="text-align:left;">
                                <?php echo esc_html($l['label']); ?>
                            </td>
                            <td style="text-align:left;">
                                <?php echo esc_html(LessonCatalog::duration_label((string) $l['duration'])); ?>
                            </td>
                            <td style="text-align:center;">
                                <input type="number"
                                       name="lesson_limit[<?php echo $slug; ?>]"
                                       value="<?php echo esc_attr((string) $current_limit); ?>"
                                       min="0"
                                       step="1"
                                       style="width:80px;">
                            </td>
                            <td class="enrolled-count" style="text-align:center;">
                                <?php echo esc_html((string) $enrolled); ?>
                            </td>
                            <td class="current-limit" style="text-align:center;">
                                <?php echo esc_html((string) $current_limit); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>

        <div class="settings-btn-row" style="margin-top:12px;">
            <button type="submit" name="save_lesson_limit" class="button button-primary">
                <span class="dashicons dashicons-yes" style="margin-right:4px;vertical-align:middle;"></span>
                Save Limits
            </button>
            <button type="button" onclick="window.location.reload();" class="button button-secondary">
                <span class="dashicons dashicons-no" style="margin-right:4px;vertical-align:middle;"></span>
                Cancel
            </button>
        </div>
    </form>
</div>
