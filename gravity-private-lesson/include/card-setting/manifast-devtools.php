<?php
return [
    [
        'id'       => 'reset_options',
        'title'    => 'Reset Options',
        'desc'     => 'Delete WP options and revert to config file defaults.',
        'file'     => 'include/card-setting/setting-devtools.php',
        'class'    => 'skibacs\\coaching\\DevToolsSetting',
        'template' => 'card-devtools.php',
        'action'   => [
            'reset_all_options',
        ],
    ],
];
