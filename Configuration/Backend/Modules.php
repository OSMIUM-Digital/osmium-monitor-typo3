<?php

use OsmiumDigital\Monitor\Controller\TokenModuleController;

return [
    TokenModuleController::MODULE_IDENTIFIER => [
        'parent' => 'tools',
        'access' => 'admin',
        'path' => '/module/tools/osmium-digital-monitor',
        'iconIdentifier' => 'module-osmium-digital-monitor',
        'labels' => 'LLL:EXT:osmium_digital_monitor/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => [
                'target' => TokenModuleController::class . '::handleRequest',
            ],
        ],
    ],
];
