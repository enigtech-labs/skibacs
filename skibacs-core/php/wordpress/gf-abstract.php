<?php
namespace core;

// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use Exception;
use GFAPI;

// =================================================================================================
//
//  GravityAbstract
//
// =================================================================================================
abstract class GravityAbstract {
    protected $session;
    protected $config_section;
    protected $form_id;
    private   $url_fingerprint;
    private $config = null;
    private $hooks_registered = false;

    /** True while Gravity Forms processes a submission of this form. */
    protected $is_submission = false;

    public function __construct($session, $config_section) {
        $this->session = $session;
        $this->config_section = $config_section;
        $all_config = $session->config;
        $this->config = (is_array($all_config) && isset($all_config[$config_section]) && is_array($all_config[$config_section]))
            ? $all_config[$config_section]
            : [];
        $this->form_id = method_exists($session, 'get_form_id')
            ? $session->get_form_id()
            : ($this->config['form_id'] ?? 0);
        $this->url_fingerprint = $this->config['finger_print'] ?? '';

        // An empty fingerprint can never match a request URL, so the form hooks
        // below would never register and the form would render with unpopulated
        // fields and no validation -- with nothing in the log to explain it.
        // This is what a missing environment config looks like at runtime, so
        // say so once instead of failing silently.
        if ($this->url_fingerprint === '') {
            error_log(sprintf(
                '[%s] No "finger_print" in config section "%s". The environment config is missing or incomplete, '
                . 'so front-end form hooks will not be registered and the form will render unpopulated.',
                is_object($session) && isset($session->abbr) ? $session->abbr : static::class,
                $config_section
            ));
        }

        // Notification fires during submission regardless of page context
        add_filter("gform_notification_{$this->form_id}", [$this, 'handle_notification'], 10, 3);

        // Gravity Forms accepts a submission at any address of the site, so the
        // checks of this form must not depend on the address of the request.
        if ($this->form_id) {
            add_filter("gform_pre_process_{$this->form_id}", [$this, 'handle_pre_process']);
        }

        // Register hooks
        if ($this->is_gravity_request()) {
            $this->register_hooks_once();
        }
    }

    private function register_hooks_once(): void {
        if (!$this->hooks_registered) {
            $this->hooks_registered = true;
            $this->register_hooks();
        }
    }

    /** Runs before Gravity Forms validates a submission of this form. */
    public function handle_pre_process($form) {
        $this->is_submission = true;
        $this->register_hooks_once();
        return $form;
    }

    # https://docs.gravityforms.com/gform_validation/
    protected function register_hooks() {
        // Admin-specific hooks  (is_admin())
        add_filter("gform_admin_pre_render_{$this->form_id}",      [$this, 'handle_admin_pre_rendering']);
        // add_action("admin_enqueue_scripts", [$this, 'custom_admin_styles']);

        add_filter("gform_entry_pre_update",                       [$this, 'handle_pre_update'],  10, 2);
        add_action("gform_after_update_entry_{$this->form_id}",    [$this, 'handle_post_update'], 10, 3);
        // Frontend-specific hooks
        add_action('wp_enqueue_scripts',                      [$this, 'enqueue_scripts'], 10, 0);
        add_filter("gform_pre_render_{$this->form_id}",       [$this, 'handle_pre_rendering']);
        add_filter("gform_pre_validation_{$this->form_id}",   [$this, 'handle_pre_validation']);
        add_filter("gform_validation_{$this->form_id}",       [$this, 'handle_validation']);
        add_action("gform_pre_submission_{$this->form_id}",   [$this, 'handle_pre_submission']);
        add_action("gform_after_submission_{$this->form_id}", [$this, 'handle_post_submission'], 10, 2);

        // Pre-submission filter and confirmation hooks
        add_filter("gform_pre_submission_filter_{$this->form_id}", [$this, 'handle_pre_submission_filter']);
        add_filter("gform_confirmation_{$this->form_id}",          [$this, 'handle_confirmation'], 10, 4);

        // Edit entry hook
        // add_filter('gravityview/edit_entry/field_value', [$this, 'handle_entry_pre_edit'], 10, 3);

        // Delete entry hook
        add_action("gform_delete_entry", [$this, '_handle_entry_deletion']);
    }


    protected function is_gravity_request() {

        // determine if the request URL contains a certain string
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ($this->url_fingerprint && isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], $this->url_fingerprint) !== false) {
            // error_log('is_gravity_request: true, REQUEST_URI=' . $_SERVER['REQUEST_URI']);
            return true;
        }

        // determine if the request is a GravityView Ajax request
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
        if (isset($_GET['gfid']) && absint(wp_unslash($_GET['gfid'])) === (int) $this->form_id) {
            // error_log('is_gravityview_request: true, gfid=' . $_GET['gfid']);
            return true;
        }

        // GF admin entry page for this form (e.g. admin.php?page=gf_entries&id=FORM_ID)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
        if (is_admin() && isset($_GET['page']) && sanitize_key(wp_unslash($_GET['page'])) === 'gf_entries'
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
            && isset($_GET['id']) && absint(wp_unslash($_GET['id'])) === (int) $this->form_id) {
            return true;
        }

        // error_log('is_gravityview_request: false');
        return false;
    }

    protected function get_entry_id() {
        // GravityView frontend edit
        if (function_exists('gravityview')) {
            $gv_entry = gravityview()->request->is_edit_entry();
            if ($gv_entry) {
                // Validate the entry belongs to this form
                $entry = GFAPI::get_entry($gv_entry->ID);
                if (!is_wp_error($entry) && (int) rgar($entry, 'form_id') === (int) $this->form_id) {
                    return $gv_entry->ID;
                }

                // Fallback: extract entry ID from GravityView URL path /entry/{id}/
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                if (isset($_SERVER['REQUEST_URI']) && preg_match('#/entry/(\d+)/?#', $_SERVER['REQUEST_URI'], $matches)) {
                    $url_entry_id = (int) $matches[1];
                    $entry = GFAPI::get_entry($url_entry_id);
                    if (!is_wp_error($entry) && (int) rgar($entry, 'form_id') === (int) $this->form_id) {
                        return $url_entry_id;
                    }
                }

                return 0;
            }
        }

        // GF admin entry editor (lid parameter)
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent form handler.
        if (isset($_GET['lid'])) return absint(wp_unslash($_GET['lid']));

        // Fallback to edit/entry params only when GravityView is NOT installed
        // (GravityView uses a hash in $_GET['edit'], not a numeric entry ID)
        if (!function_exists('gravityview')) {
            if (isset($_GET['edit']))  return absint(wp_unslash($_GET['edit']));
            if (isset($_GET['entry'])) return absint(wp_unslash($_GET['entry']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return 0;
    }

    public function _handle_entry_deletion($entry_id) {
        // check if the entry belongs to the form
        $entry = GFAPI::get_entry($entry_id);
        if ($entry['form_id'] == $this->form_id)
            $this->handle_entry_deletion($entry_id);
    }

    public function enqueue_scripts() { }
    public function handle_pre_rendering($form) { return $form; }
    public function handle_admin_pre_rendering($form) { return $form; }
    public function handle_pre_validation($form) { return $form; }
    public function handle_validation($validation_result) { return $validation_result; }
    public function handle_pre_submission($form) { }
    public function handle_post_submission($entry, $form) { }
    public function handle_entry_deletion($entry_id) { }
    public function handle_pre_update($entry, $original_entry) { return $entry; }
    public function handle_post_update($form, $entry_id, $original_entry) { }
    public function handle_pre_submission_filter($form) { return $form; }
    public function handle_confirmation($confirmation, $form, $entry, $ajax) { return $confirmation; }
    public function handle_notification($notification, $form, $entry) { return $notification; }

    /**
     * Reconcile the overall is_valid flag by scanning all fields for failed_validation.
     * Call this after custom validation to ensure the form-level flag reflects field-level state.
     */
    protected function update_is_valid($validation_result) {
        $is_valid = true;
        $form = $validation_result['form'];
        foreach ($form['fields'] as &$field) {
            if ($field->failed_validation) {
                $is_valid = false;
                break;
            }
        }
        $validation_result['is_valid'] = $is_valid;
        return $validation_result;
    }

    /**
     * Log field IDs and messages for all fields that failed validation.
     */
    protected function log_failed_fields($field_map): void {
        $failed_fields = array_filter($field_map, function($field) {
            return $field->failed_validation;
        });

        $failed_field_ids = array_map(function($field) {
            return "[$field->id] $field->validation_message";
        }, $failed_fields);

        if (!empty($failed_field_ids)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log("Failed Fields: " . implode(', ', $failed_field_ids));
        }
    }

    /**
     * Get the configuration for the current section.
     *
     * @return array
     */
    protected function get_config(): array {
        return $this->config;
    }

    /**
     * Create a field map (fid => field) for the form.
     *
     * @param array $form The Gravity Forms form object.
     * @return array An associative array mapping field IDs to field objects.
     */
    private $cached_fields;
    private $cached_form;
    protected function get_field_map($form): array {
        // Check if the form is the same as the cached form
        if( $this->cached_form === $form ) {
            $fields = $this->cached_fields;
        }
        // Otherwise, create a new field map
        else {
            $fields = [];
            foreach ($form['fields'] as &$field) {
                $fields[$field->id] = &$field;
            }
            // cache the field map
            $this->cached_fields = $fields;
            $this->cached_form = $form;
        }
        return $fields;
    }


    /**
     * Get the field ID map (field_name => field ID)
     *
     * @return array An associative array mapping field names to field IDs.
     */
    private $cached_fids = null;  // field_name => field_id
    protected function get_fid_map(): array {
        if($this->cached_fids == null) {
            $this->cached_fids = $this->get_config()['fid_map'];
        }
        return $this->cached_fids;
    }
}

?>