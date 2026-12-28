<?php
// Prevent direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}



/***************************************************************************************************************
 * Class LBRetVal
 *
 * A simple class to encapsulate a return value with success status, error message, and extra data.
 **************************************************************************************************************/
class LBRetVal {
    public bool $success;
    public $value;
    public string $error;
    public array $extra;

    public function __construct(bool $success, $value=null, string $error = '', array $extra = []) {
        $this->success = $success;
        $this->value = $value;
        $this->error = $error;
        $this->extra = $extra;
    }

    public static function true(): self {
        static $instance = null;
        if ($instance === null) {
            $instance = new self(true);
        }
        return $instance;
    }
}



// =================================================================================================
//
//  Transaction Manager
//
// =================================================================================================
class LBTransactionManager {
    private $wpdb;
    private $level = 0;
    private $commiited = 0;
    private $abort = 0;

    // Constructor to begin the transaction
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    // Method to begin the transaction
    public function beginTransaction() {
        if ($this->level++ == 0) {
            $this->wpdb->query('START TRANSACTION');
        }
    }

    // Method to commit the transaction
    public function commit() {

        if($this->level == 0) {
            throw new Exception('Commit called without a transaction');
        }

        // If the transaction is committed, increment the committed count
        $this->commiited++;
        if (--$this->level == 0) {
            if( $this->abort > 0 ) {
                $this->wpdb->query('ROLLBACK');
            } else {
                $this->wpdb->query('COMMIT');
            }
        }
    }

    // Method to rollback the transaction
    public function rollback() {
        if($this->level == 0) {
            throw new Exception('Commit called without a transaction');
        }

        // If the transaction is rolled back, increment the abort count
        $this->abort++;
        if (--$this->level == 0) {
            $this->wpdb->query('ROLLBACK');
        }
    }

    // Destructor to ensure rollback if not committed
    public function __destruct() {
        if ($this->level > 0) {
            $this->rollback();
        }
    }
}


// =================================================================================================
//
//  Dummy Transaction Manager
//
// =================================================================================================
class LBDummyTransactionManager {

    // Constructor to begin the transaction
    public function __construct() {
    }

    // Method to begin the transaction
    public function beginTransaction() {
    }

    // Method to commit the transaction
    public function commit() {
    }

    // Method to rollback the transaction
    public function rollback() {
    }
}


/** Message shown in place of a form that the user may not use. */
trait FormNotice
{
    protected function form_notice(string $text): string
    {
        $html = '<p>' . esc_html($text) . '</p>';
        if (!is_user_logged_in()) {
            $html .= '<p><a href="' . esc_url(wp_login_url((string) get_permalink())) . '">' . esc_html('Log in') . '</a></p>';
        }
        return $html;
    }
}

// =================================================================================================
//
//  PricingStructure
//
// =================================================================================================
trait PricingStructure {
    private static $PRICING_OPTIONS_KEY  = SLB_ABBR . '_pricing_options';

    public static function get_pricing(): array
    {
        $pricing = get_option(self::$PRICING_OPTIONS_KEY);
        if (!$pricing || !is_array($pricing)) {
            // Fallback to default config if no pricing set
            $default_config = BookingSession::get_instance()->get_config();
            $pricing = [
                'winter_booking' => $default_config['winter_booking']['pricing'],
                'summer_booking' => $default_config['summer_booking']['pricing'],
            ];
        }
        return $pricing;
    }

    public static function set_pricing(array $new_pricing): void
    {
        update_option(self::$PRICING_OPTIONS_KEY, $new_pricing);
    }
}
