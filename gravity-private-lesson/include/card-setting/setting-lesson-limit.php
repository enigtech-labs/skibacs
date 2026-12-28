<?php
namespace skibacs\coaching;

use Exception;
use skibacs\coaching\core\CardSettingAbstract;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonLimitSetting
 *
 * Admin card to edit the per-lesson registration limit.
 *
 * - Limit is a non-negative integer.
 * - 0 is treated as "uncapped" (no enforcement in validate_lesson_capacity).
 * - Each active non-waitlist registration consumes one slot.
 * - Waitlist rows are not registration-limit-enforced regardless of limit.
 */
class LessonLimitSetting extends CardSettingAbstract
{
    protected function save_lesson_limit(array $form_data): string
    {
        $this->assert_admin();

        $rows = $form_data['lesson_limit'] ?? [];
        if (!is_array($rows) || empty($rows)) {
            throw new Exception('No limit rows submitted.');
        }

        $catalog = LessonCatalog::get_instance();
        $changed = 0;
        foreach ($rows as $slug => $value) {
            $slug = (string) $slug;
            if ($slug === '') {
                continue;
            }

            $existing = $catalog->by_slug($slug);
            if ($existing === null) {
                continue;
            }

            $new_limit = (int) $value;
            if ($new_limit < 0) {
                throw new Exception("Limit for '{$slug}' must be a non-negative integer.");
            }

            if ((int) $existing['limit'] === $new_limit) {
                continue;
            }

            $catalog->set_limit($slug, $new_limit);
            $changed++;
        }

        if ($changed === 0) {
            return 'No limit changes detected.';
        }
        return sprintf('%d limit%s updated.', $changed, $changed === 1 ? '' : 's');
    }

    private function assert_admin(): void
    {
        if (!current_user_can('administrator')) {
            throw new Exception('Only administrators can perform this action.');
        }
    }
}
