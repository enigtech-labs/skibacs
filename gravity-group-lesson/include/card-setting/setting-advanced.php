<?php
namespace skibacs\lesson;

use Exception;
use skibacs\core\CardSettingAbstract;

if (!defined('ABSPATH')) {
    exit;
}

class AdvancedAdminSetting extends CardSettingAbstract
{
    protected function save_form_id(array $form_data): string
    {
        if (!current_user_can('administrator')) {
            throw new Exception('Only administrators can perform this action.');
        }

        $new_id = (int)($form_data['form_id'] ?? 0);
        if ($new_id < 0) {
            throw new Exception('Form ID must be a non-negative integer.');
        }

        $option_key = $this->session->abbr . '_form_id';
        $old_id = (int)($this->session->form_id ?? 0);
        update_option($option_key, $new_id, false);
        $this->session->property_cache['form_id'] = $new_id;

        if ($old_id !== $new_id) {
            $this->maybe_log_journal('form_id.change', [
                'old_form_id' => $old_id,
                'new_form_id' => $new_id,
            ]);
        }

        return sprintf('Form ID updated to %d.', $new_id);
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
            // swallow
        }
    }
}
