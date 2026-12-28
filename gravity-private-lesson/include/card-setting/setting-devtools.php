<?php
namespace skibacs\coaching;

use Exception;
use skibacs\coaching\core\CardSettingAbstract;

if (!defined('ABSPATH')) {
    exit;
}

class DevToolsSetting extends CardSettingAbstract
{
    /**
     * Delete all plugin WP options and revert to config file defaults.
     */
    protected function reset_all_options(array $form_data): string
    {
        $this->assert_admin();

        $abbr = $this->session->abbr;
        $reverted = [];

        // 1. form_id option
        $option_form_id = $abbr . '_form_id';
        $old_form_id = get_option($option_form_id, null);
        if ($old_form_id !== null && $old_form_id !== false) {
            delete_option($option_form_id);
            $config = $this->session->config['private-lesson-registration'] ?? [];
            $default = $config['default_form_id'] ?? 0;
            $reverted[] = sprintf('form_id: %s → %d (config default)', $old_form_id, $default);
        } else {
            $reverted[] = 'form_id: already at config default';
        }

        // 2. lesson catalog option
        $old_catalog = get_option(LessonCatalog::OPTION_KEY, null);
        if ($old_catalog !== null && $old_catalog !== false) {
            delete_option(LessonCatalog::OPTION_KEY);
            $reverted[] = 'lesson_catalog: deleted (will reload from build/env/lesson-catalog.json)';
        } else {
            $reverted[] = 'lesson_catalog: already at config default';
        }

        // 3. lesson catalog backup transient
        delete_transient(LessonCatalog::OPTION_KEY . '_backup');

        // Clear cached form_id so the session re-reads from config
        if (isset($this->session->property_cache['form_id'])) {
            unset($this->session->property_cache['form_id']);
        }

        $this->maybe_log_journal('devtools.reset_options', [
            'reverted' => $reverted,
        ]);

        return 'Options reverted to config defaults. ' . implode(' | ', $reverted);
    }

    private function assert_admin(): void
    {
        if (!current_user_can('administrator')) {
            throw new Exception('Only administrators can perform this action.');
        }
    }

    private function maybe_log_journal(string $event, array $payload): void
    {
        try {
            if (!method_exists($this->session, 'get_database_manager')) {
                return;
            }
            $db = $this->session->get_database_manager();
            if (!$db || !method_exists($db, 'log_into_journal')) {
                return;
            }
            $form_id = (int) ($this->session->form_id ?? 0);
            $db->log_into_journal($form_id, $event, "form:{$form_id}", $payload);
        } catch (\Throwable $e) {
            // swallow — journaling is best-effort
        }
    }
}
