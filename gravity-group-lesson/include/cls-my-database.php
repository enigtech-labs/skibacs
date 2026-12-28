<?php
namespace skibacs\lesson;

use skibacs\core\SingletonTrait;
use skibacs\core\DatabaseManagerAbstract;
use skibacs\core\Result;

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}



// =================================================================================================
//
//  Database Manager
//
// =================================================================================================

class DatabaseManager extends DatabaseManagerAbstract
{
    const ABBR = LR_ABBR;

    use SingletonTrait;

    protected function __construct()
    {
        parent::__construct();
    }
}