<?php
namespace skibacs\lesson;

use Exception;
use skibacs\core\CardSettingAbstract;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class LimitSetting
 *
 * Handles POST actions for updating lesson capacity limits.
 */
class LimitSetting extends CardSettingAbstract
{
    /**
     * Handle the "save_limits" action.
     *
     * @param array $form_data Typically $_POST.
     * @return string Success message to display.
     * @throws Exception
     */
    protected function save_limits(array $form_data): string
    {
        error_log('LimitSetting::save_limits() called');

        if (empty($form_data['limit']) || !is_array($form_data['limit'])) {
            throw new Exception('No limit data provided.');
        }

        $pricing     = $this->session->pricing;
        $new_limits  = $form_data['limit'];
        $db          = $this->session->get_database_manager();
        $form_id     = $this->session->form_id;     // <-- GET FORM ID

        // Update only "limit" fields within pricing
        foreach ($new_limits as $group => $lessons) {
            if (empty($lessons) || !isset($pricing[$group]['choices'])) {
                continue;
            }

            foreach ($lessons as $lesson_name => $new_limit) {

                if (!isset($pricing[$group]['choices'][$lesson_name])) {
                    continue;
                }

                $new_limit = (int) $new_limit;

                $old_limit = isset($pricing[$group]['choices'][$lesson_name]['limit'])
                    ? (int) $pricing[$group]['choices'][$lesson_name]['limit']
                    : null;

                // Only update & log if changed
                if ($old_limit === $new_limit) {
                    continue;
                }

                // Update limit
                $pricing[$group]['choices'][$lesson_name]['limit'] = $new_limit;

                // Log into journal with form_id
                $db->log_into_journal(
                    $form_id,
                    'lesson_limit.update',
                    "{$group}::{$lesson_name}",
                    [
                        'old_limit' => $old_limit,
                        'new_limit' => $new_limit,
                        'group'     => $group,
                        'lesson'    => $lesson_name,
                        'form_id'   => $form_id,   // <-- INCLUDED IN EXTRA
                    ]
                );
            }
        }

        // Persist pricing
        $this->session->save_pricing($pricing);

        return 'Lesson capacity limits updated successfully.';
    }

    /**
     * Reset all limits to the defaults from config.
     *
     * @param array $form_data Typically $_POST.
     * @return string Success message.
     * @throws Exception
     */
    protected function reset_limits(array $form_data): string
    {
        error_log('LimitSetting::reset_limits() called');

        $default_pricing = $this->session->config['group-lesson-registration']['default_pricing'] ?? null;
        if (!$default_pricing) {
            throw new Exception('Default pricing configuration not found.');
        }

        $this->session->save_pricing($default_pricing);
        return 'Lesson capacity limits reset to default values.';
    }
}
