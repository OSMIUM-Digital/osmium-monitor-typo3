<?php

/*
 * Runs before site resolution, so /.well-known/seeyou-monitor answers on every host of the installation,
 * also on domains without their own site configuration.
 */
return [
    'frontend' => [
        'seeyou/monitor/status' => [
            'target' => \Seeyou\Monitor\Middleware\StatusMiddleware::class,
            'after' => [
                'typo3/cms-core/normalized-params-attribute',
            ],
            'before' => [
                'typo3/cms-frontend/site',
            ],
        ],
    ],
];
