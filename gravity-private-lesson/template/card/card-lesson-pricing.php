<?php
/**
 * Template: card-lesson-pricing.php
 *
 * View / edit the eight administered lesson prices: for each lesson kind and
 * each day type, a base rate and a per-additional-person fee. Follows the
 * same shell, table, and edit-toggle pattern as card-lesson-limit.php and
 * reuses the card stylesheet already enqueued by the admin page.
 *
 * The eight values are presented as two labelled sections of a weekday /
 * weekend grid, but they are one form with one Save: a submission either
 * stores all eight or stores nothing.
 */

if (!defined('ABSPATH')) {
    exit;
}

use skibacs\coaching\LessonPricing;

$action = $this->get_action();
$nounce = $this->get_nounce();

$prices = LessonPricing::get_instance()->all_decimals();

$sections = [
    LessonPricing::PRIVATE_KIND => [
        'heading' => 'Private Lesson',
        'desc'    => 'Charged for a single-day lesson.',
    ],
    LessonPricing::HOUSEHOLD_KIND => [
        'heading' => 'Household Group Lesson',
        'desc'    => 'Charged for a multi-day lesson.',
    ],
];

$rate_rows = [
    'base' => [
        'header' => 'Base rate',
        'phrase' => 'base rate',
    ],
    'addl' => [
        'header' => 'Additional person',
        'phrase' => 'additional person',
    ],
];

$day_columns = [
    LessonPricing::WEEKDAY => 'Weekday',
    LessonPricing::WEEKEND => 'Weekend',
];

$editing = isset($_GET['edit_prices']);
?>

<div class="settings-card" style="position:relative;">
    <p class="description" style="margin-bottom:12px;">
        These eight amounts price every lesson booking. The lesson's kind and
        the day it starts on select one cell; a lesson starting on Saturday or
        Sunday, or with no recognized start day, uses the weekend column. The
        base rate is charged once for the booking; the additional-person rate
        is charged for each person after the first.
    </p>

    <?php if ($editing): ?>
        <!-- ====== EDIT MODE ====== -->
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field($action, $nounce); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">

            <?php foreach ($sections as $kind => $section): ?>
                <h3 style="margin:24px 0 4px;"><?php echo esc_html($section['heading']); ?></h3>
                <p class="description"><?php echo esc_html($section['desc']); ?></p>

                <table class="settings-table widefat">
                    <thead>
                        <tr class="table-head">
                            <th style="text-align:left;">Rate</th>
                            <?php foreach ($day_columns as $day_label): ?>
                                <th style="width:160px; text-align:center;"><?php echo esc_html($day_label); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rate_rows as $rate => $row): ?>
                            <tr>
                                <th scope="row" style="text-align:left;"><?php echo esc_html($row['header']); ?></th>
                                <?php foreach ($day_columns as $day => $day_label): ?>
                                    <?php
                                    $key = $kind . '_' . $day . '_' . $rate;
                                    $id  = 'pl-price-' . str_replace('_', '-', $key);
                                    ?>
                                    <td style="text-align:center;">
                                        <label class="screen-reader-text" for="<?php echo esc_attr($id); ?>">
                                            <?php echo esc_html($section['heading'] . ' ' . $day_label . ' ' . $row['phrase']); ?>
                                        </label>
                                        <input type="number"
                                               id="<?php echo esc_attr($id); ?>"
                                               name="price[<?php echo esc_attr($key); ?>]"
                                               value="<?php echo esc_attr($prices[$key]); ?>"
                                               step="0.01"
                                               min="0"
                                               style="width:120px;">
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>

            <div class="settings-btn-row" style="margin-top:12px;">
                <button type="submit" name="save_lesson_pricing" class="button button-primary settings-btn-small">Save</button>
                <a href="<?php echo esc_url(remove_query_arg('edit_prices')); ?>" class="button button-secondary settings-btn-small">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <!-- ====== READ-ONLY VIEW ====== -->
        <?php foreach ($sections as $kind => $section): ?>
            <h3 style="margin:24px 0 4px;"><?php echo esc_html($section['heading']); ?></h3>
            <p class="description"><?php echo esc_html($section['desc']); ?></p>

            <table class="settings-table widefat">
                <thead>
                    <tr class="table-head">
                        <th style="text-align:left;">Rate</th>
                        <?php foreach ($day_columns as $day_label): ?>
                            <th style="width:160px; text-align:center;"><?php echo esc_html($day_label); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rate_rows as $rate => $row): ?>
                        <tr>
                            <th scope="row" style="text-align:left;"><?php echo esc_html($row['header']); ?></th>
                            <?php foreach ($day_columns as $day => $day_label): ?>
                                <td style="text-align:center;">$<?php echo esc_html($prices[$kind . '_' . $day . '_' . $rate]); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>

        <div style="position:absolute;right:30px;bottom:14px;display:flex;gap:14px;align-items:center;">
            <a href="<?php echo esc_url(add_query_arg('edit_prices', 1, remove_query_arg(['success', 'error']))); ?>" class="door-edit-icon" title="Edit" style="position:static;">&#9998; Edit</a>
        </div>
    <?php endif; ?>
</div>
