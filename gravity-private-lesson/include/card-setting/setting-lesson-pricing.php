<?php
namespace skibacs\coaching;

use Exception;
use skibacs\coaching\core\CardSettingAbstract;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonPricingSetting
 *
 * Admin card to edit the eight administered lesson prices: for each lesson
 * kind (private, household) and each day type (weekday, weekend), a base
 * rate and a per-additional-person fee.
 *
 * The save is all-or-nothing across all eight. It reuses the same administrator check as the
 * other private-lesson cards, and the shared card dispatcher handles the
 * nonce, the redirect, and the success or error notice.
 */
class LessonPricingSetting extends CardSettingAbstract
{
    protected function save_lesson_pricing(array $form_data): string
    {
        $this->assert_admin();

        $values = $form_data['price'] ?? [];
        if (!is_array($values) || empty($values)) {
            throw new Exception('No price values submitted.');
        }

        LessonPricing::get_instance()->save($values);

        return 'Lesson prices updated.';
    }

    private function assert_admin(): void
    {
        if (!current_user_can('administrator')) {
            throw new Exception('Only administrators can perform this action.');
        }
    }
}
