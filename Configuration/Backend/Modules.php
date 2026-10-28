<?php

use Seeyou\Monitor\Controller\TokenModuleController;

return [
    TokenModuleController::MODULE_IDENTIFIER => [
        'parent' => 'tools',
        'access' => 'admin',
        'path' => '/module/tools/seeyou-monitor',
        'iconIdentifier' => 'module-seeyou-monitor',
        'labels' => 'LLL:EXT:seeyou_monitor/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => TokenModuleController::class . '::handleRequest',
            ],
        ],
    ],
];
