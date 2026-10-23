<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'seeyou Monitor',
    'description' => 'Liefert dem seeyou Domain-Tool signiert und nur lesend den Stand der Installation (TYPO3-, PHP- und Datenbankversion, Extensions, Scheduler).',
    'category' => 'services',
    'author' => 'seeyou Werbeagentur',
    'author_company' => 'seeyou Werbeagentur',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-14.99.99',
            'php' => '8.1.0-8.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
    'autoload' => [
        'psr-4' => ['Seeyou\\Monitor\\' => 'Classes/'],
    ],
];
