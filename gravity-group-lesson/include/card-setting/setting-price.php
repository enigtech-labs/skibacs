<?php
namespace skibacs\lesson;

use Exception;
use skibacs\core\DownloadableCardSetting;

/**
 * PriceSetting
 * Handles saving updates to lesson prices, plus JSON export/import/revert.
 *
 * Export/import/revert plumbing lives in DownloadableCardSetting; this class
 * contributes the price-specific payload, import, and revert hooks.
 */
class PriceSetting extends DownloadableCardSetting
{
    private const UPLOAD_FIELD = 'pricing_json_file';

    /**
     * Handle form submission for price updates.
     */
    protected function save_prices(array $form_data): string
    {
        if (empty($form_data['price']) || !is_array($form_data['price'])) {
            throw new Exception('No price data provided.');
        }

        $new_prices = $form_data['price'];
        $pricing    = $this->session->pricing;

        // Journal logger + form ID
        $db      = $this->session->get_database_manager();
        $form_id = $this->session->form_id;

        // Collect all changes for this save action
        $changes = [];

        // Update prices by group and lesson
        foreach ($new_prices as $group => $lessons) {
            if (!isset($pricing[$group]['choices'])) {
                continue;
            }

            foreach ($lessons as $lesson_name => $price_set) {
                if (!isset($pricing[$group]['choices'][$lesson_name])) {
                    continue;
                }

                foreach (['member', 'guest', 'instructor'] as $tier) {
                    if (!isset($price_set[$tier])) {
                        continue;
                    }

                    $new_price = (float) $price_set[$tier];
                    $old_price = isset($pricing[$group]['choices'][$lesson_name][$tier])
                        ? (float) $pricing[$group]['choices'][$lesson_name][$tier]
                        : null;

                    // Only track & update if changed
                    if ($old_price === $new_price) {
                        continue;
                    }

                    // Update price
                    $pricing[$group]['choices'][$lesson_name][$tier] = $new_price;

                    // Record this single change into the batch
                    $changes[] = [
                        'group'     => $group,
                        'lesson'    => $lesson_name,
                        'tier'      => $tier,
                        'old_price' => $old_price,
                        'new_price' => $new_price,
                    ];
                }
            }
        }

        // Save back to WordPress option
        $this->session->save_pricing($pricing);

        // Only log if there were actual changes
        if (!empty($changes)) {
            $db->log_into_journal(
                $form_id,
                'lesson_price.bulk_update',
                "form:{$form_id}",
                [
                    'form_id' => $form_id,
                    'changes' => $changes,
                ]
            );
        }

        return 'Lesson pricing updated successfully.';
    }

    // ============================================================
    // JSON export / import / revert — action method names kept to
    // match card metadata + template hidden inputs.
    // ============================================================

    protected function download_pricing_json(array $form_data): string
    {
        return $this->handle_download($form_data);
    }

    protected function upload_pricing_json(array $form_data): string
    {
        // Capture the previous payload BEFORE the import overwrites it.
        $previous_payload = $this->session->export_pricing();
        $previous_json = wp_json_encode(
            $previous_payload,
            JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        $this->handle_upload($form_data);

        $this->maybe_log_journal('lesson_price.option_upload', [
            'form_id'          => (int) ($this->session->form_id ?? 0),
            'previous_pricing' => $previous_json ?: null,
        ]);

        return 'Pricing option uploaded and applied successfully. You have 1 hour to revert if something went wrong.';
    }

    protected function revert_pricing_json(array $form_data): string
    {
        $this->assert_admin();
        $this->revert_backup();

        $this->maybe_log_journal('lesson_price.option_revert', [
            'form_id' => (int) ($this->session->form_id ?? 0),
        ]);

        return 'Reverted pricing option to the previous backup successfully.';
    }

    // ============================================================
    // DownloadableCardSetting hooks
    // ============================================================

    protected function export_payload(): array
    {
        return $this->session->export_pricing();
    }

    protected function import_uploaded_file(array $upload): int
    {
        $this->session->import_pricing($upload);
        return 0; // count not tracked by session->import_pricing
    }

    protected function revert_backup(): void
    {
        $this->session->revert_pricing();
    }

    protected function get_upload_field_name(): string
    {
        return self::UPLOAD_FIELD;
    }

    protected function get_download_filename(): string
    {
        return sprintf(
            'pricing-option-form-%s-%s.json',
            (int) ($this->session->form_id ?? 0),
            gmdate('Ymd-His')
        );
    }
}
