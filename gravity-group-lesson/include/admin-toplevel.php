<?php
namespace skibacs\lesson;

defined('ABSPATH') or exit;

use skibacs\core\SingletonTrait;
use skibacs\core\TopLevelAdminAbstract;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


class TopLevelAdmin extends TopLevelAdminAbstract {

    use SingletonTrait;

    protected const PAGE_TITLE = 'Group Lesson';
    protected const MENU_TITLE = 'Group Lesson';
    public const SLUG = LR_ABBR . '-lesson-admin';
    protected const ICON = 'dashicons-welcome-learn-more';
    protected const POSITION = 21;

    public function __construct($session) {

        parent::__construct();

        $this->add_page('lesson_admin',  new LessonAdmin($session, self::SLUG), true);
        $this->add_page('report_admin',  new ReportAdmin($session, self::SLUG));
        $this->add_page('registration_admin', new RegistrationManagementAdmin($session, self::SLUG));

        $config = $session->config['group-lesson-registration'] ?? [];
        if (!empty($config['dev_mode'])) {
            $this->add_page('devtools_admin', new DevToolsAdmin($session, self::SLUG));
        }
    }
}

