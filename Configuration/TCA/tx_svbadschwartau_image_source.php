<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Bildquelle',
        'label' => 'folder',
        'hideTable' => true,
        'security' => ['ignorePageTypeRestriction' => true],
        'versioningWS' => true,
        'delete' => 'deleted',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'typeicon_classes' => ['default' => 'content-image'],
    ],
    'types' => [
        '0' => ['showitem' => 'folder, link_target'],
    ],
    'columns' => [
        'folder' => [
            'label' => 'Bildordner',
            'config' => [
                'type' => 'folder',
                'minitems' => 1,
                'size' => 8,
            ],
        ],
        'link_target' => [
            'label' => 'Link beim Klick auf das Bild',
            'description' => 'Der Link gilt für alle Ordner dieser Quelle. Leer lassen für Bilder ohne Link.',
            'config' => ['type' => 'link'],
        ],
    ],
];
