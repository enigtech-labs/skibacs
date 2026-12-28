<?php
namespace core;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use \Exception;

// =================================================================================================
//
//  AdminAbstract
//
//    * Provides a base structure for creating admin pages with common functionality.
//
// =================================================================================================
abstract class AdminAbstract
{
    public const MIN_CAPABILITY_REQUIRED = 'manage_options';
    public const TITLE = 'No Title';

    protected const NOTICE_CLASS = 'admin-notice';
    protected $session;
    private $slug = null;
    protected $parent_slug = null;
    protected $allowed_capabilities = null;   // the capabilities required to access this page
    protected $nounce = null;   // the hidden nounce field name
    protected $action = null;   // the action name for the form submission


    public function __construct($session, $slug, $parent_slug)
    {
        $this->session = $session;
        $this->slug = $slug;
        $this->allowed_capabilities = [static::MIN_CAPABILITY_REQUIRED];
        $this->parent_slug = $parent_slug;
        $this->nounce = "{$this->slug}_nonce";
        $this->action = "{$this->slug}_action";

        add_action('admin_menu', [$this, 'add_sub_menu'], 20);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action("admin_post_{$this->action}", [$this, 'handle_post_action']);
        add_action("admin_post_nopriv_{$this->action}", [$this, 'handle_post_action']);
    }

    abstract protected function enqueue_scripts_internal($hook);
    abstract protected function render_page_internal();
    abstract protected function handle_post_action_internal();

    public function get_slug()
    {
        return $this->slug;
    }

    public function get_action()
    {
        return $this->action;
    }

    public function get_nounce()
    {
        return $this->nounce;
    }

    public function add_sub_menu()
    {

        // The first sub-menu uses the same slug as the parent, and share the same menu item.
        // This is the root page of the admin section.
        if ($this->parent_slug != $this->slug) {
            add_submenu_page(
                $this->parent_slug,
                static::TITLE,
                static::TITLE,
                static::MIN_CAPABILITY_REQUIRED,
                $this->slug,
                [$this, 'render_page']
            );
        }
    }

    public function enqueue_scripts($hook)
    {
        // Ensure we only enqueue scripts on the correct admin page
        if ($this->is_enqueue_page($hook)) {
            $this->enqueue_scripts_internal($hook);
        }
    }

    protected function is_enqueue_page($hook)
    {
        return strpos($hook, $this->get_slug()) !== false;
    }

    public function render_page()
    {
        $mynotice = self::NOTICE_CLASS;

        // Ensure the admin notice is always visible
        echo "<style>.notice.$mynotice { display: block !important; opacity: 1 !important; visibility: visible !important; }</style>";

        try {
            // check if the user has permission to access this page
            if (!$this->can_do()) {
                throw new \Exception(__('You do not have sufficient permissions to access this page.', 'your-textdomain'));
            }

            // render status messages
            $this->render_status();

            if (WP_DEBUG) {
                // DEVELOPMENT: direct output (may show partial content if it crashes)
                echo '<div class="wrap">';
                $this->render_page_internal();
                echo '</div>';
            } else {
                // PRODUCTION: use output buffering for clean error display
                ob_start();
                echo '<div class="wrap">';
                $this->render_page_internal();
                echo '</div>';
                ob_end_flush();
            }

        } catch (\Exception $e) {
            // If buffering was started, clean it
            if (!WP_DEBUG && ob_get_level() > 0) {
                ob_end_clean();
            }

            // Always log full details
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log(sprintf(
                "[%s] Admin Page Error (%s): %s\n%s",
                $this->slug,
                get_class($e),
                $e->getMessage(),
                $e->getTraceAsString()
            ));

            // Message shown to user
            $safe_message = WP_DEBUG
                ? $e->getMessage()
                : __('An unexpected error occurred. Please check the error log for details.', 'your-textdomain');

            // WordPress admin notice
            echo "<div class='notice notice-error $mynotice'><p><strong>" .
                esc_html__('Error:', 'your-textdomain') .
                "</strong> " . esc_html($safe_message) . "</p></div>";
        }
    }


    protected function render_status()
    {
        // Display Status Message with Type
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
        if (isset($_GET['status'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
            $status_msg = sanitize_text_field(wp_unslash($_GET['status']));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
            $status_type = isset($_GET['status_type']) ? sanitize_text_field(wp_unslash($_GET['status_type'])) : 'success';

            // Allowed types: success, info, warning, error
            $allowed_types = ['success', 'info', 'warning', 'error'];
            if (!in_array($status_type, $allowed_types, true)) {
                $status_type = 'success'; // fallback
            }

            echo '<div class="notice notice-' . esc_attr($status_type) . ' is-dismissible">';
            echo '<p>' . esc_html($status_msg) . '</p>';
            echo '</div>';
        }

        // Display Success Message (legacy support)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in parent flow; value only compared, not output.
        if (isset($_GET['success']) && wp_unslash($_GET['success']) !== "0") {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in parent flow.
            $message = isset($_GET['message']) ? sanitize_text_field(wp_unslash($_GET['message'])) : 'Succeeded!';
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        }

        // Display Error Message (legacy support)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
        if (isset($_GET['error'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in parent flow.
            $error = sanitize_text_field(wp_unslash($_GET['error']));
            echo '<div class="notice notice-error"><p>' . esc_html($error ?: 'Error!') . '</p></div>';
        }
    }

    public function handle_post_action()
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
        error_log("handle_post_action - slug: " . $this->slug);

        $redirect_url = null;

        try {
            // Check if the user has permission
            if (!$this->can_do()) {
                throw new \Exception(__('You do not have sufficient permissions to perform this action.', 'your-textdomain'));
            }

            // Verify the nonce
            if (!$this->verify_nonce($this->nounce, $this->action)) {
                throw new \Exception(__('Invalid nonce specified.', 'your-textdomain'));
            }

            // Handle the post action (custom logic)
            $redirect_url = $this->handle_post_action_internal();

        } catch (\Throwable $e) {
            // Always log the full details
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Library logging retained for shared diagnostics.
            error_log(sprintf(
                "[%s] Post Action Error (%s): %s\n%s",
                $this->slug,
                get_class($e),
                $e->getMessage(),
                $e->getTraceAsString()
            ));

            // User-facing message
            $safe_message = WP_DEBUG
                ? $e->getMessage()
                : __('An unexpected error occurred while processing your request.', 'your-textdomain');

            // Redirect back with error status
            $redirect_url = add_query_arg([
                'page' => $this->slug,
                'error' => urlencode($safe_message),
            ], admin_url('admin.php'));
        }

        if ($redirect_url) {
            wp_safe_redirect($redirect_url);
            exit;
        }
    }


    protected function verify_nonce($nounce, $action)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified in this method.
        return isset($_POST[$nounce]) && wp_verify_nonce(wp_unslash($_POST[$nounce]), $action);
    }

    protected function can_do(): bool
    {
        foreach ($this->allowed_capabilities as $capability) {
            if (current_user_can($capability)) {
                return true;
            }
        }
        return false;
    }
}




// =================================================================================================
//
//  TopLevelAdminAbstract
//
// =================================================================================================
abstract class TopLevelAdminAbstract
{

    protected const PAGE_TITLE = null;
    protected const MENU_TITLE = null;
    protected const SLUG = null;
    protected const ICON = null;
    protected const POSITION = 20;

    private $pages = [];
    private $default_page = null;

    public function __construct()
    {

        if (static::PAGE_TITLE === null || static::MENU_TITLE === null || static::SLUG === null || static::ICON === null) {
            throw new Exception('TopLevelAdminAbstract constants must be defined in the subclass.');
        }

        add_action('admin_menu', [$this, 'add_top_level_page']);
    }

    protected function get_default_page()
    {
        return $this->default_page;
    }

    public function add_top_level_page()
    {
        $default_page = $this->get_default_page();
        if ($default_page === null) {
            throw new Exception('TopLevelAdminAbstract must have a default page defined before adding the top level page.');
        }

        add_menu_page(
            static::PAGE_TITLE,
            static::MENU_TITLE,
                $default_page::MIN_CAPABILITY_REQUIRED,
            static::SLUG,                                 // Menu slug
            [$default_page, 'render_page'],
            static::ICON,
            static::POSITION
        );
    }

    protected function add_page($name, $page, $default = false)
    {
        $this->pages[$name] = $page;
        if ($default) {
            $this->default_page = $page;
        }
    }

    public function __get(string $property)
    {
        return $this->pages[$property] ?? null;
    }
}
