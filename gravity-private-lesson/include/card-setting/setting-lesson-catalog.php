<?php
namespace skibacs\coaching;

use Exception;
use skibacs\coaching\core\DownloadableCardSetting;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LessonCatalogSetting
 *
 * Admin card to edit the per-lesson catalog metadata: label, sport,
 * duration, and time_slot. The slug is immutable once published.
 *
 * Limits are managed on a separate card (LessonLimitSetting) to keep
 * each form focused and reduce save-conflict risk.
 *
 * JSON export / import / revert behaviour is inherited from
 * DownloadableCardSetting — this class only supplies the catalog-specific
 * payload, import, and revert hooks.
 */
class LessonCatalogSetting extends DownloadableCardSetting
{
    private const ALLOWED_SPORTS    = ['ski', 'snowboard'];
    private const ALLOWED_DURATIONS = ['single-day', 'multi-day'];
    private const UPLOAD_FIELD      = 'catalog_json_file';

    protected function save_lesson_catalog(array $form_data): string
    {
        $this->assert_admin();

        $rows = $form_data['lesson_row'] ?? [];
        if (!is_array($rows) || empty($rows)) {
            throw new Exception('No lesson rows submitted.');
        }

        $catalog = LessonCatalog::get_instance();
        $changed = 0;
        foreach ($rows as $slug => $patch) {
            $slug = (string) $slug;
            if ($slug === '' || !is_array($patch)) {
                continue;
            }

            $existing = $catalog->by_slug($slug);
            if ($existing === null) {
                continue;
            }

            $clean = [
                'label'     => isset($patch['label'])     ? trim((string) $patch['label']) : (string) $existing['label'],
                'sport'     => isset($patch['sport'])     ? (string) $patch['sport']       : (string) $existing['sport'],
                'duration'  => isset($patch['duration'])  ? (string) $patch['duration']    : (string) $existing['duration'],
                'time_slot' => isset($patch['time_slot']) ? trim((string) $patch['time_slot']) : (string) $existing['time_slot'],
            ];

            if (!in_array($clean['sport'], self::ALLOWED_SPORTS, true)) {
                throw new Exception("Invalid sport '{$clean['sport']}' for lesson '{$slug}'.");
            }
            if (!in_array($clean['duration'], self::ALLOWED_DURATIONS, true)) {
                throw new Exception("Invalid duration '{$clean['duration']}' for lesson '{$slug}'.");
            }

            // Skip if nothing actually changed
            if (
                $clean['label']     === (string) $existing['label']
                && $clean['sport']    === (string) $existing['sport']
                && $clean['duration'] === (string) $existing['duration']
                && $clean['time_slot'] === (string) $existing['time_slot']
            ) {
                continue;
            }

            $catalog->update($slug, $clean);
            $changed++;
        }

        if ($changed === 0) {
            return 'No changes detected.';
        }
        return sprintf('%d lesson%s updated.', $changed, $changed === 1 ? '' : 's');
    }

    // ============================================================
    // JSON export / import / revert — action methods kept under their
    // existing names to match card metadata + template hidden inputs.
    // ============================================================

    protected function download_catalog_json(array $form_data): string
    {
        return $this->handle_download($form_data);
    }

    protected function upload_catalog_json(array $form_data): string
    {
        $msg = $this->handle_upload($form_data);
        // Catalog wording stays the same as before for UX continuity.
        return preg_replace('/^Imported successfully/', 'Catalog imported successfully', $msg, 1);
    }

    protected function revert_catalog_json(array $form_data): string
    {
        $this->assert_admin();
        $this->revert_backup();
        return 'Catalog reverted to the state before the last import.';
    }

    // ============================================================
    // DownloadableCardSetting hooks
    // ============================================================

    protected function export_payload(): array
    {
        return LessonCatalog::get_instance()->export();
    }

    protected function import_uploaded_file(array $upload): int
    {
        if (!is_uploaded_file($upload['tmp_name'])) {
            throw new Exception('Invalid file upload.');
        }
        $raw = file_get_contents($upload['tmp_name']);
        if ($raw === false || $raw === '') {
            throw new Exception('Uploaded file is empty.');
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new Exception('Invalid JSON in uploaded file.');
        }

        $catalog = LessonCatalog::get_instance();
        $catalog->backup();
        return $catalog->import($decoded);
    }

    protected function revert_backup(): void
    {
        LessonCatalog::get_instance()->revert();
    }

    protected function get_upload_field_name(): string
    {
        return self::UPLOAD_FIELD;
    }

    protected function get_download_filename(): string
    {
        return sprintf('lesson-catalog-%s.json', gmdate('Ymd-His'));
    }
}
