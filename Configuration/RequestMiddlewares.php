<?php

/*
 * Runs before site resolution, so /.well-known/osmium-digital-monitor answers on every host of the installation,
 * also on domains without their own site configuration.
 */
return [
    'frontend' => [
        'osmium-digital/monitor/status' => [
            'target' => \OsmiumDigital\Monitor\Middleware\StatusMiddleware::class,
            'after' => [
                'typo3/cms-core/normalized-params-attribute',
            ],
            'before' => [
                'typo3/cms-frontend/site',
            ],
        ],
    ],
];
