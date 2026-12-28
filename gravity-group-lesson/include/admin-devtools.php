<?php
namespace skibacs\lesson;

defined('ABSPATH') or exit;

use skibacs\core\AdminCardAbstract;

class DevToolsAdmin extends AdminCardAbstract
{
    protected const SLUG = LR_ABBR . '-devtools';
    public const TITLE = 'Dev Tools';

    public function __construct($session, $parent_slug)
    {
        parent::__construct($session, static::SLUG, $parent_slug);

        $this->CARD_SETTINGS = $session->plugin_dir . 'include/card-setting/manifast-devtools.php';
    }

    protected function enqueue_scripts_internal($hook)
    {
        wp_enqueue_style('lr-settings-card-style', LR_PLUGIN_URL . 'asset/css/lesson-settings-card.css', [], '1.0.42');
        wp_enqueue_script('jquery');
    }
}
