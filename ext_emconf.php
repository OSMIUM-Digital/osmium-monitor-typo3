<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Osmium Digital Monitor',
    'description' => 'Liefert dem Domain-Tool signiert und nur lesend den Stand der Installation (TYPO3-, PHP- und Datenbankversion, Extensions, Scheduler).',
    'category' => 'services',
    'author' => 'Osmium Digital',
    'author_company' => 'Osmium Digital',
    'state' => 'stable',
    'version' => '2.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-14.99.99',
            'php' => '8.1.0-8.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
    'autoload' => [
        'psr-4' => ['OsmiumDigital\\Monitor\\' => 'Classes/'],
    ],
];
