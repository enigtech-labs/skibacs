<?php
namespace skibacs\coaching;

defined('ABSPATH') or exit;

use skibacs\coaching\core\SingletonTrait;
use skibacs\coaching\core\TopLevelAdminAbstract;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


class TopLevelAdmin extends TopLevelAdminAbstract {

    use SingletonTrait;

    protected const PAGE_TITLE = 'Private Lesson';
    protected const MENU_TITLE = 'Private Lesson';
    public const SLUG = PL_ABBR . '-lesson-admin';
    protected const ICON = 'dashicons-welcome-learn-more';
    protected const POSITION = 22;

    // private $registration_admin;
    // private $report_admin;

    public function __construct($session) {

        parent::__construct();

        $this->add_page('lesson_admin',       new LessonAdmin($session, self::SLUG), true);
        $this->add_page('registration_admin', new RegistrationManagementAdmin($session, self::SLUG));
        $this->add_page('report_admin',       new ReportAdmin($session, self::SLUG));

        $config = $session->config['private-lesson-registration'] ?? [];
        if (!empty($config['dev_mode'])) {
            $this->add_page('devtools_admin', new DevToolsAdmin($session, self::SLUG));
        }
    }
}

