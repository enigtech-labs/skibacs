<?php
namespace skibacs\coaching;

// Prevent direct access to the file
defined('ABSPATH') or exit;

use skibacs\coaching\core\AdminCardAbstract;


// =================================================================================================
//
//  LessonAdmin
//
// =================================================================================================

class LessonAdmin extends AdminCardAbstract
{
    protected const SLUG = PL_ABBR . '-lesson';
    public const TITLE = 'Lesson Management';

    public function __construct($session, $parent_slug)
    {
        // First sub-menu use the same slug as the parent
        parent::__construct($session, $parent_slug,  $parent_slug);

        $this->CARD_SETTINGS = $session->plugin_dir . 'include/card-setting/manifast-management.php';
    }

    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style('pl-settings-card-style', PL_PLUGIN_URL . 'asset/css/lesson-settings-card.css', [], '1.0.42');
        wp_enqueue_script('jquery');
    }

}
