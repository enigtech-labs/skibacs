<?php
namespace core;

use \Exception;


if (!defined('ABSPATH')) { exit; }


// =================================================================================================
//  CardSettingAbstract
// =================================================================================================
abstract class CardSettingAbstract
{
    protected $session;
    protected $parent_slug;
    protected $slug;
    protected $meta = [];

    public function __construct($session, $parent_slug, array $meta)
    {
        $this->session     = $session;
        $this->parent_slug = $parent_slug;
        $this->meta        = $meta;
        $this->slug        = $parent_slug . '_' . ($meta['id'] ?? 'undefined');
    }

    protected function get_card_id(): string
    {
        return $this->meta['id'] ?? 'undefined';
    }

    protected function get_actions(): array
    {
        $action = $this->meta['action'] ?? [];
        if (is_string($action)) $action = [$action];
        return $action;
    }

    /**
     * Entry point called by AdminCardAbstract.
     * Includes the triggering action name for routing.
     */
    public function handle_card_action(array $form_data, string $submit_key): string
    {
        return $this->invoke_action_handler($form_data, $submit_key);
    }

    /**
     * Dynamic routing based on action name.
     * Looks for a method with the same name as the action.
     * Falls back to handle_post_action() if not found.
     */
    protected function invoke_action_handler(array $form_data, string $submit_key): string
    {
        // ✅ Try to find a method named after the action, like "save_limit()"
        if (method_exists($this, $submit_key)) {
            return $this->{$submit_key}($form_data);
        }

        // ✅ Fallback to handle_post_action() for backward compatibility
        if (method_exists($this, 'handle_post_action')) {
            return $this->handle_post_action($form_data, $submit_key);
        }

        throw new Exception(sprintf(
            "No handler method found for action '%s' in card '%s'.",
            $submit_key,
            static::class
        ));
    }

    /**
     * Optional base method (can be overridden).
     * Only used when no specific method matches the action.
     */
    protected function handle_post_action(array $form_data, string $submit_key): string
    {
        throw new Exception("Action handler not implemented for {$submit_key}.");
    }
}


// =================================================================================================
//  DownloadableCardSetting
// =================================================================================================
/**
 * Base class for card settings that expose a JSON download / upload / revert
 * trio (export, import, undo-last-import). Subclasses provide:
 *
 *   - export_payload()         : assemble the data array to encode
 *   - import_uploaded_file()   : apply a $_FILES[...] entry, return item count
 *   - revert_backup()          : roll back the previous import
 *   - get_upload_field_name()  : matches the file input's name= attribute
 *   - get_download_filename()  : suggested filename for the download response
 *
 * Subclasses can either:
 *   (a) name their action methods `download_json` / `upload_json` /
 *       `revert_json` and let the inherited concrete handlers fire directly,
 *       or
 *   (b) keep their existing action method names (matched against the card
 *       metadata + template hidden inputs) and have those methods delegate
 *       into `handle_download()`, `handle_upload()`, `handle_revert()`.
 *
 * Also provides shared helpers `assert_admin()` and `maybe_log_journal()`.
 */
abstract class DownloadableCardSetting extends CardSettingAbstract
{
    abstract protected function export_payload(): array;
    abstract protected function import_uploaded_file(array $upload): int;
    abstract protected function revert_backup(): void;
    abstract protected function get_upload_field_name(): string;
    abstract protected function get_download_filename(): string;

    public function download_json(array $form_data): string
    {
        return $this->handle_download($form_data);
    }

    public function upload_json(array $form_data): string
    {
        return $this->handle_upload($form_data);
    }

    public function revert_json(array $form_data): string
    {
        return $this->handle_revert($form_data);
    }

    /** Streams the encoded payload as a download response and exits. */
    protected function handle_download(array $form_data): string
    {
        $this->assert_admin();

        $payload = $this->export_payload();
        $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!$json) {
            throw new Exception('Failed to encode JSON payload.');
        }

        $filename = $this->get_download_filename();
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($json));
        echo $json;
        exit;
    }

    protected function handle_upload(array $form_data): string
    {
        $this->assert_admin();

        $field = $this->get_upload_field_name();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in parent settings page.
        if (empty($_FILES[$field])) {
            throw new Exception('No JSON file uploaded.');
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in parent settings page.
        $count = $this->import_uploaded_file($_FILES[$field]);

        if ($count > 0) {
            return sprintf(
                'Imported successfully (%d items). You have 1 hour to revert if something went wrong.',
                $count
            );
        }
        return 'Imported successfully. You have 1 hour to revert if something went wrong.';
    }

    protected function handle_revert(array $form_data): string
    {
        $this->assert_admin();
        $this->revert_backup();
        return 'Reverted to the previous backup successfully.';
    }

    protected function assert_admin(): void
    {
        if (!current_user_can('administrator')) {
            throw new Exception('Only administrators can perform this action.');
        }
    }

    protected function maybe_log_journal(string $event, array $payload): void
    {
        try {
            if (!is_object($this->session) || !method_exists($this->session, 'get_database_manager')) {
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



// =================================================================================================
//  AdminCardAbstract
// =================================================================================================
abstract class AdminCardAbstract extends AdminAbstract
{
    protected $CARD_CONTAINER_PATH;     // default: plugin_dir_path(__FILE__) . 'template/card-container.php'
    protected $CARD_SETTINGS;           // default: PLUGIN_DIR . 'include/card-setting/card-settings.php'
    protected $CARD_TEMPLATE_ROOT;      // default: PLUGIN_DIR . 'template/card/'


    protected static $cached_cards = [];
    protected $cards = [];

    public function __construct($session, $slug, $parent_slug)
    {
        parent::__construct($session, $slug, $parent_slug);

        $this->CARD_CONTAINER_PATH = plugin_dir_path(__FILE__) . 'template/card-container.php';
        $this->CARD_SETTINGS = $session->plugin_dir . 'include/card-setting/card-settings.php';
        $this->CARD_TEMPLATE_ROOT = $session->plugin_dir . 'template/card/';
    }


    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style(
            'settings-card-style',
            plugin_dir_url(__FILE__) . 'asset/css/settings-card-basic.css',
            [],
            '1.0.20'
        );
        wp_enqueue_script('jquery');
    }

    protected function load_cards(): array
    {
        $slug = $this->get_slug();
        if (!empty(self::$cached_cards[$slug])) return self::$cached_cards[$slug];

        $cards_file = $this->CARD_SETTINGS;
        if (!file_exists($cards_file)) {
            throw new Exception('Cards metadata file missing: ' . esc_html($cards_file));
        }

        $cards = include $cards_file;
        if (!is_array($cards) || empty($cards)) {
            throw new Exception('Invalid or empty card metadata.');
        }

        self::$cached_cards[$slug] = $cards;
        return $cards;
    }

    protected function render_page_internal()
    {
        $this->cards = $this->load_cards();

        $firstKey  = array_key_first($this->cards);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
        $active_tab = isset($_GET['tab'])
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
            ? sanitize_key(wp_unslash($_GET['tab']))
            : ($this->cards[$firstKey]['id'] ?? 'unknown');

        $admin_slug = $this->get_slug();
        $cards      = $this->cards;
        $card_template_root = $this->CARD_TEMPLATE_ROOT;

        $card_container_path = $this->CARD_CONTAINER_PATH;
        if (file_exists($card_container_path)) {
            include $card_container_path;
        } else {
            echo '<div style="padding:40px;text-align:center;color:#888;">Template card-container.php not found.</div>';
        }
    }

    protected function handle_post_action_internal(): string
    {
        $cards = $this->load_cards();
        $message = '';
        $tag = 'unknown';

        foreach ($cards as $card_meta) {
            $actions = $card_meta['action'] ?? [];
            if (is_string($actions)) $actions = [$actions];

            $submit_key = null;
            foreach ($actions as $key) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in parent flow.
                if (isset($_POST[$key])) {
                    $submit_key = $key;
                    break;
                }
            }
            if ($submit_key === null) continue;

            $tag = $card_meta['id'] ?? 'unknown';

            $className = $card_meta['class'] ?? null;
            $classFile = $card_meta['file']  ?? null;
            if (!$className || !$classFile) {
                throw new Exception("Card metadata requires 'class' and 'file' for id: {$tag}");
            }

            // Support both absolute and relative file paths
            $absPath = (strpos($classFile, '/') === 0 || strpos($classFile, ABSPATH) === 0)
                ? $classFile
                : rtrim($this->session->plugin_dir, '/') . '/' . ltrim($classFile, '/');
            if (!file_exists($absPath)) {
                throw new Exception("Card class file not found: {$absPath}");
            }
            require_once $absPath;

            if (!class_exists($className)) {
                throw new Exception("Card class not found: {$className}");
            }

            $card = new $className($this->session, $this->get_slug(), $card_meta);

            if (!is_subclass_of($card, CardSettingAbstract::class)) {
                throw new Exception("{$className} must extend " . CardSettingAbstract::class);
            }

            // Pass the action name too
            try {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Card handlers intentionally receive raw unslashed form payload and validate per action.
                $message = $card->handle_card_action(wp_unslash($_POST), $submit_key);
            } catch (\Exception $e) {
                $safe_message = WP_DEBUG ? $e->getMessage() : 'An error occurred while processing your request.';
                return admin_url(
                    'admin.php?page=' . $this->get_slug() .
                    "&tab={$tag}&error=" . urlencode($safe_message)
                );
            }
            break;
        }

        if ($message === '') {
            throw new Exception('No valid card matched for submitted action.');
        }

        return admin_url(
            'admin.php?page=' . $this->get_slug() .
            "&tab={$tag}&success=1&message=" . urlencode($message)
        );
    }
}
