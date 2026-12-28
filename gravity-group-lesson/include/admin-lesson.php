<?php
namespace skibacs\lesson;

// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\core\AdminCardAbstract;


// =================================================================================================
//
//  LessonAdmin
//
// =================================================================================================

class LessonAdmin extends AdminCardAbstract
{
    protected const SLUG = LR_ABBR . '-lesson';
    public const TITLE = 'Lesson Management';

    public function __construct($session, $parent_slug)
    {
        // First sub-menu use the same slug as the parent
        parent::__construct($session, $parent_slug,  $parent_slug);

        $this->CARD_SETTINGS = $session->plugin_dir . 'include/card-setting/manifast-management.php';
    }

    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style('settings-card-style', LR_PLUGIN_URL . 'asset/css/lesson-settings-card.css', [], '1.0.30');
        wp_enqueue_script('jquery');
    }

}
