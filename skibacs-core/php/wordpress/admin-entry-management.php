<?php
namespace core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


/**
 * EntryManagementAdmin
 *
 * Base class for admin pages that manage Gravity Forms entries with
 * list/view/edit/delete/save capabilities. Subclasses provide the
 * config key and can override hooks to customize behavior
 * (e.g. delete protection, journal logging, additional modes).
 */
abstract class EntryManagementAdmin extends AdminAbstract
{

    static protected $PER_PAGE = 20;

    protected $form_id;

    /**
     * Returns the config section key used to look up field definitions
     * (e.g. 'registration'). Used for:
     *   - $this->session->config[$key]['list_fields']
     *   - $this->session->get_fid_map($key)
     *   - $this->session->get_fields($key, $form_id)
     */
    abstract protected function get_config_key(): string;

    /**
     * Whether the edit/save feature is enabled.
     * Subclasses override to return true to enable editing.
     */
    protected function is_edit_enabled(): bool
    {
        return false;
    }


    public function __construct($session, $parent_slug)
    {
        parent::__construct($session, static::SLUG, $parent_slug);
        $this->form_id = $session->get_form_id();
    }

    /**
     * Safely retrieve a field list from the config section.
     * Returns an empty array (and logs a warning) if the key is missing.
     */
    protected function get_config_field_list(string $field_list_key): array
    {
        $config_key = $this->get_config_key();
        $section = $this->session->config[$config_key] ?? null;
        if (!is_array($section) || !isset($section[$field_list_key])) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log(static::class . ": config['{$config_key}']['{$field_list_key}'] is missing.");
            return [];
        }
        return (array) $section[$field_list_key];
    }


    // =========================================================================
    //  Customization Points — Titles & Labels
    // =========================================================================

    protected function get_list_title(): string { return static::TITLE; }
    protected function get_view_title(): string { return 'View Entry Details'; }
    protected function get_edit_title(): string { return 'Edit Entry'; }
    protected function get_search_placeholder(): string { return 'Search...'; }


    // =========================================================================
    //  Customization Points — Row & Footer Actions
    // =========================================================================

    /**
     * Renders per-row action buttons in the list table.
     * Subclasses can override to add custom actions (e.g. check-in).
     */
    protected function render_row_actions(array $entry, int $entry_id, array $fields): void
    {
        // Edit button
        if ($this->is_edit_enabled()) {
            $edit_url = admin_url('admin.php?page=' . $this->get_slug() . '&mode=edit&entry_id=' . $entry_id);
            echo '<a href="' . esc_url($edit_url) . '" class="button" title="Edit this entry">✏️</a> ';
        }

        // View in Gravity Forms
        $form_id = $entry['form_id'] ?? 0;
        $gf_url = admin_url('admin.php?page=gf_entries&view=entry&id=' . absint($form_id) . '&lid=' . absint($entry_id));
        echo '<a href="' . esc_url($gf_url) . '" class="button" title="View in Gravity Forms">📄</a> ';

        // Delete button
        echo '<button type="submit" name="delete_single" value="' . esc_attr($entry_id) . '" '
            . 'class="button button-danger" title="Delete this entry" '
            . 'onclick="return confirm(\'Are you sure you want to delete this entry?\');">🗑️</button>';
    }

    /**
     * Renders footer action buttons below the list table.
     * Subclasses can override to add custom actions (e.g. "New" button).
     */
    protected function render_list_footer_actions(): void
    {
        echo '<button type="submit" name="delete_entries" class="button button-danger" '
            . 'title="Delete selected entries">🗑️ Delete Selected</button>';
    }

    /**
     * Renders a single field value in the list table.
     * Handles common Gravity Forms field types: id (as link), name (first+last), arrays.
     * Subclasses can override for custom field rendering.
     */
    protected function render_field_value(string $fname, array $field, array $entry, array $fid_map): void
    {
        if ($fname === 'id') {
            $entry_id = $entry['id'] ?? 0;
            $view_url = admin_url('admin.php?page=' . $this->get_slug() . '&mode=view&entry_id=' . esc_attr($entry_id));
            echo '<a href="' . esc_url($view_url) . '">' . esc_html($entry_id) . '</a>';
        } elseif (strtolower($fname) === 'name' || strtolower($field['label']) === 'name') {
            $fid = $fid_map[$fname] ?? null;
            if ($fid) {
                $first = rgar($entry, $fid . '.3');
                $last = rgar($entry, $fid . '.6');
                echo esc_html(trim(($first ?: '') . ' ' . ($last ?: '')));
            }
        } else {
            $fid = $fid_map[$fname] ?? $fname;
            $val = rgar($entry, $fid);
            if (is_array($val)) {
                echo esc_html(implode(', ', $val));
            } else {
                echo esc_html($val ?: '');
            }
        }
    }


    // =========================================================================
    //  Rendering
    // =========================================================================

    protected function render_page_internal()
    {
        if (!class_exists('GFAPI')) {
            echo '<div class="notice notice-error"><p><strong>Gravity Forms</strong> plugin is required but not active.</p></div>';
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
        $mode = isset($_GET['mode']) ? sanitize_key(wp_unslash($_GET['mode'])) : 'list';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
        $entry_id = isset($_GET['entry_id']) ? intval(wp_unslash($_GET['entry_id'])) : 0;

        $this->dispatch_mode($mode, $entry_id);
    }

    /**
     * Dispatches to the appropriate render method based on the mode.
     * Subclasses can override to add additional modes (e.g. check-in).
     */
    protected function dispatch_mode(string $mode, int $entry_id): void
    {
        switch ($mode) {
            case 'view':
                if (!$entry_id) {
                    throw new \Exception('Invalid entry ID.');
                }
                $this->render_entry_detail($entry_id);
                break;

            case 'edit':
                if (!$this->is_edit_enabled()) {
                    throw new \Exception('Edit is not enabled.');
                }
                if (!$entry_id) {
                    throw new \Exception('Invalid entry ID.');
                }
                $this->render_entry_edit($entry_id);
                break;

            default:
                $this->render_list();
                break;
        }
    }

    protected function render_list()
    {
        $config_key = $this->get_config_key();

        // get fields
        [$fields] = $this->get_selected_fields($this->get_config_field_list('list_fields'));
        $fid_map = $this->session->get_fid_map($config_key);

        // Get query parameters
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
        $search_query = isset($_GET['search']) ? sanitize_text_field(wp_unslash($_GET['search'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Request is read-only and handled by calling flow.
        $current_page = max(1, isset($_GET['paged']) ? intval(wp_unslash($_GET['paged'])) : 1);
        $offset = ($current_page - 1) * static::$PER_PAGE;

        // Compose Search Criteria
        $search_criteria = [];
        if (!empty($search_query)) {
            $search_criteria['field_filters']['mode'] = 'any';
            foreach ($fields as $fname => $field) {
                $search_criteria['field_filters'][] = [
                    'key' => $field['fid'],
                    'value' => $search_query,
                    'operator' => 'contains',
                ];
            }
        }

        // Fetch Entries
        $total_entries = 0;
        $entries = \GFAPI::get_entries(
            $this->form_id,                                                 // form ID
            $search_criteria,                                               // search criteria
            ['sort_field' => 'date_created', 'sort_direction' => 'DESC'],   // sorting
            ['offset' => $offset,'page_size' => static::$PER_PAGE,],        // paging
            $total_entries                                                  // total count
        );
        $total_pages = ceil($total_entries / static::$PER_PAGE);

        if (is_wp_error($entries)) {
            throw new \Exception('Error fetching entries.');
        }

        // Pass variables to template
        include dirname(__FILE__) . '/template/entry-list.php';
    }


    protected function render_entry_detail($entry_id)
    {
        $config_key = $this->get_config_key();

        [$fields, $entry] = $this->get_selected_fields($this->get_config_field_list('view_fields'), $entry_id);
        $entry = $this->extend_entry($entry);

        include dirname(__FILE__) . '/template/entry-view.php';
    }

    /**
     * Hook for subclasses to inject synthetic/computed values into the
     * entry array before it is rendered. Default returns the entry
     * unchanged. Subclasses can fetch related data (e.g. Gravity Forms
     * entry notes) and stash them under a known key so the standard
     * field-loop in entry-view.php can render them via rgar().
     */
    protected function extend_entry(array $entry): array
    {
        return $entry;
    }

    protected function render_entry_edit($entry_id)
    {
        $config_key = $this->get_config_key();

        [$fields, $entry] = $this->get_selected_fields($this->get_config_field_list('edit_fields'), $entry_id);

        include dirname(__FILE__) . '/template/entry-edit.php';
    }


    // =========================================================================
    //  POST Action Handling
    // =========================================================================

    protected function handle_post_action_internal(): string
    {
        // Handle bulk delete
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in parent admin handler.
        if (isset($_POST['delete_entries'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in parent admin handler.
            $entry_ids = isset($_POST['entry_ids']) ? array_map('intval', wp_unslash($_POST['entry_ids'])) : [];
            return $this->delete_entries($entry_ids);
        }
        // Handle single delete
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in parent admin handler.
        if (isset($_POST['delete_single'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in parent admin handler.
            return $this->delete_entries([intval(wp_unslash($_POST['delete_single']))]);
        }
        // Handle save
        $submit_action = rgpost('submit_action', 'null');
        switch ($submit_action) {
            case 'save':
                if (!$this->is_edit_enabled()) {
                    throw new \Exception('Edit is not enabled.');
                }
                return $this->save_entry();
            default:
                return admin_url('admin.php?page=' . $this->get_slug());
        }
    }


    // =========================================================================
    //  Delete
    // =========================================================================

    protected function delete_entries($entry_ids): string
    {
        check_admin_referer($this->action, $this->nounce);

        // check if any entries are selected
        if (empty($entry_ids)) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
            $redirect_url = isset($_POST['redirect_url']) ? esc_url_raw(wp_unslash($_POST['redirect_url'])) : admin_url('admin.php?page=' . $this->get_slug());
            $redirect_url = add_query_arg(['error' => 1, 'message' => 'No entries selected.'], $redirect_url);
            return $redirect_url;
        }

        // delete entries
        $not_deletable = [];
        $blocked_reasons = [];
        $deleted = [];

        foreach ($entry_ids as $entry_id) {
            $entry = \GFAPI::get_entry($entry_id);
            if (is_wp_error($entry))
                continue;

            $block_reason = $this->get_delete_block_reason($entry);
            if ($block_reason !== null) {
                $not_deletable[] = $entry_id;
                $blocked_reasons[$entry_id] = $block_reason;
                continue;
            }

            $result = \GFAPI::delete_entry($entry_id);
            if (is_wp_error($result)) {
                continue;
            }

            $deleted[] = $entry_id;
            $this->on_entry_deleted($entry);
        }

        // Compose redirect message
        if (!empty($not_deletable)) {
            $msg = $this->get_delete_block_message($not_deletable, $blocked_reasons);

            if (!empty($deleted)) {
                $msg .= ' Other selected entries were deleted successfully.';
                $success = true;
            } else {
                $success = false;
            }
        } else {
            $msg = 'Entries deleted successfully.';
            $success = true;
        }


        // Redirect URL
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
        $redirect_url = isset($_POST['redirect_url']) ? esc_url_raw(wp_unslash($_POST['redirect_url'])) : admin_url('admin.php?page=' . $this->get_slug());
        $redirect_url = add_query_arg(
            [
                'success' => ($success ? 1 : 0),
                ($success ? 'message' : 'error') => urlencode($msg),
            ],
            $redirect_url
        );

        return $redirect_url;
    }

    /**
     * Returns a reason string if the entry cannot be deleted, or null if deletion is allowed.
     * Subclasses override to add domain-specific protections (e.g. paid entries).
     */
    protected function get_delete_block_reason(array $entry): ?string
    {
        return null;
    }

    /**
     * Builds the user-facing message for blocked deletions.
     * Subclasses can override to customize the message.
     */
    protected function get_delete_block_message(array $not_deletable, array $blocked_reasons): string
    {
        $max_ids = 3;
        $shown_ids = array_slice($not_deletable, 0, $max_ids);
        $msg = 'Cannot delete entry #' . implode(', #', $shown_ids);
        if (count($not_deletable) > $max_ids) {
            $msg .= '... and more';
        }
        $msg .= '.';
        return $msg;
    }

    /**
     * Called after an entry is successfully deleted.
     * Subclasses can override to add journal logging or other side effects.
     */
    protected function on_entry_deleted(array $entry): void
    {
        // No-op by default
    }


    // =========================================================================
    //  Save
    // =========================================================================

    private function save_entry(): string
    {
        $config_key = $this->get_config_key();

        // Retrieve entry ID
        $entry_id = intval(rgpost('entry_id', 0));
        if (!$entry_id) {
            throw new \Exception('Invalid entry ID.');
        }

        // get fields
        [$fields, $entry] = $this->get_selected_fields($this->get_config_field_list('edit_fields'), $entry_id);

        // Update entry fields securely
        foreach ($fields as $fname => $field_data) {
            $fid = $fields[$fname]['fid'] ?? null;
            if ($fid) {
                $value = rgpost($fname, '');
                $entry[$fid] = sanitize_text_field($value);
            }
        }

        // Save updated entry
        $update_result = \GFAPI::update_entry($entry);
        if (is_wp_error($update_result)) {
            throw new \Exception('Failed to update entry.');
        }

        // Redirect with success message
        return admin_url('admin.php?page=' . $this->get_slug() . '&mode=view&entry_id=' . $entry_id . '&success=1&message=' . urlencode('Entry updated successfully.'));
    }


    // =========================================================================
    //  Helpers
    // =========================================================================

    protected function get_selected_fields($field_names, $entry_id = 0): array
    {
        $config_key = $this->get_config_key();

        // Retrieve fields using the same filtering logic as render_entry_edit()
        $fields = $this->session->get_fields($config_key, $this->form_id);

        // Apply filter to include only the specified fields
        $fields = array_intersect_key($fields, array_flip($field_names));

        // $entry
        $entry = [];
        if ($entry_id) {
            $entry = \GFAPI::get_entry($entry_id);
            if (is_wp_error($entry)) {
                throw new \Exception('Entry not found.');
            }
        }

        return [$fields, $entry];
    }
}
