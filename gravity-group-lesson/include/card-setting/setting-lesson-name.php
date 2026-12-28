<?php
namespace skibacs\lesson\cards;

use skibacs\core\CardSettingAbstract;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Card: Lesson Name Editor
 * Allows admin to update the display label for each lesson in the pricing array.
 */
class CardLessonName extends CardSettingAbstract
{
    /**
     * Handle form submission to update lesson labels.
     *
     * @param array $form_data Usually $_POST.
     * @return string  Success message.
     * @throws Exception
     */
    protected function save_lesson_name(array $form_data): string
    {
        if (empty($form_data['lesson_label']) || !is_array($form_data['lesson_label'])) {
            throw new Exception('No lesson label data provided.');
        }

        $new_labels = $form_data['lesson_label'];
        $pricing    = $this->session->pricing;
        $form_id    = $this->session->form_id;

        // Get DB manager for journaling
        $db = $this->session->get_database_manager();

        // Update the label under each group and lesson
        foreach ($new_labels as $group => $lessons) {
            if (!isset($pricing[$group]['choices']) || !is_array($lessons)) {
                continue;
            }

            foreach ($lessons as $lesson_name => $new_label) {
                if (!isset($pricing[$group]['choices'][$lesson_name])) {
                    continue;
                }

                $clean_label = sanitize_text_field($new_label);

                // Get old label (if any)
                $old_label = $pricing[$group]['choices'][$lesson_name]['label'] ?? '';

                // Only do anything (and log) if the value actually changed
                if ($clean_label === $old_label) {
                    continue;
                }

                // Update pricing
                $pricing[$group]['choices'][$lesson_name]['label'] = $clean_label;

                // Log value change into journal
                // scope: what area this belongs to
                // action: what happened
                // target_id: identify the specific lesson (group + lesson_name)
                // extra: before/after values and any useful context
                $db->log_into_journal(
                    $form_id,
                    'lesson_name.update',
                    "{$group}::{$lesson_name}",
                    [
                        'old_label' => $old_label,
                        'new_label' => $clean_label,
                        'group'     => $group,
                        'lesson'    => $lesson_name,
                        'form_id'   => $form_id,
                    ]
                );
            }
        }

        // Save back into WordPress option
        $this->session->save_pricing($pricing);

        return 'Lesson names updated successfully.';
    }
}
