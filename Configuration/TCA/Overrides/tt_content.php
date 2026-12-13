<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', [
    'label' => 'Newsticker',
    'value' => 'svbs_newsticker',
    'icon' => 'content-text',
    'group' => 'default',
    'description' => 'Zeigt die zentral im Backend-Modul „Newsticker“ verwalteten Kurzmeldungen an.',
]);

$GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes']['svbs_newsticker'] = 'content-text';
ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_svbs_ticker_categories' => [
        'label' => 'Newsticker-Kategorien',
        'description' => 'Keine Auswahl: alle aktiven Meldungen. Bei mehreren Kategorien reicht eine Übereinstimmung.',
        'config' => [
            'type' => 'category',
            'relationship' => 'oneToMany',
        ],
    ],
]);
$GLOBALS['TCA']['tt_content']['types']['svbs_newsticker'] = [
    // TYPO3 13.4 adds the placement, language and access fields automatically.
    // Messages are edited only in the dedicated Newsticker backend module.
    'showitem' => 'tx_svbs_ticker_categories',
];

ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', [
    'label' => 'Zufallsbild',
    'value' => 'svbs_random_image',
    'icon' => 'content-image',
    'group' => 'default',
    'description' => 'Zeigt ein zufälliges Bild mit dem Link seines Quellordners.',
]);
$GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes']['svbs_random_image'] = 'content-image';
ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_svbs_image_sources' => [
        'label' => 'Bildquellen',
        'description' => 'Pro Quelle einen oder mehrere öffentliche Ordner und optional ein gemeinsames Linkziel auswählen. Unterordner werden nicht durchsucht.',
        'config' => [
            'type' => 'inline',
            'foreign_table' => 'tx_svbadschwartau_image_source',
            'foreign_field' => 'parent_uid',
            'foreign_sortby' => 'sorting',
            'minitems' => 1,
            'appearance' => [
                'newRecordLinkTitle' => 'Bildquelle hinzufügen',
                'useSortable' => true,
            ],
        ],
    ],
]);
$GLOBALS['TCA']['tt_content']['types']['svbs_random_image'] = [
    'showitem' => '
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
            --palette--;;general,
            --palette--;;headers,
        --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.images,
            tx_svbs_image_sources,
        --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance,
            --palette--;;frames,
            --palette--;;appearanceLinks,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:categories,
            categories,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
            --palette--;;language,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
            --palette--;;hidden,
            --palette--;;access,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:notes,
            rowDescription,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended
    ',
];
