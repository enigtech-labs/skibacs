<?php
namespace skibacs\coaching;

use skibacs\coaching\core\SingletonTrait;
use skibacs\coaching\core\DatabaseManagerAbstract;
use skibacs\coaching\core\Result;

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
    const ABBR = PL_ABBR;

    use SingletonTrait;

    protected function __construct()
    {
        parent::__construct();
    }
}