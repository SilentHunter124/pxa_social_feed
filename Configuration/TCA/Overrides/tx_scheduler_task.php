<?php

declare(strict_types=1);

use Pixelant\PxaSocialFeed\Task\ImportTask;
use Pixelant\PxaSocialFeed\Utility\SchedulerUtility;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

if ((new Typo3Version())->getMajorVersion() < 14) {
    return;
}

$ll = 'LLL:EXT:pxa_social_feed/Resources/Private/Language/locallang_be.xlf:';
ExtensionManagementUtility::addTCAcolumns('tx_scheduler_task', [
    'pxasocialfeed_run_all_configs' => [
        'label' => $ll . 'scheduler.run_all_configs',
        'onChange' => 'reload',
        'config' => ['type' => 'check', 'default' => 0],
    ],
    'pxasocialfeed_configs' => [
        'label' => $ll . 'scheduler.configs',
        'displayCond' => 'FIELD:pxasocialfeed_run_all_configs:=:0',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectMultipleSideBySide',
            'itemsProcFunc' => SchedulerUtility::class . '->populateConfigurationItems',
            'items' => [],
            'size' => 10,
            'minitems' => 1,
            'maxitems' => 999999,
        ],
    ],
    'pxasocialfeed_receiver_email' => [
        'label' => $ll . 'scheduler.receiver_email',
        'config' => ['type' => 'email', 'default' => ''],
    ],
    'pxasocialfeed_sender_email' => [
        'label' => $ll . 'scheduler.sender_email',
        'config' => ['type' => 'email', 'default' => ''],
    ],
]);
ExtensionManagementUtility::addTcaSelectItemGroup('tx_scheduler_task', 'tasktype', 'pxa_social_feed', 'Pxa Social Feed');
ExtensionManagementUtility::addRecordType(
    [
        'label' => $ll . 'task.import.name',
        'description' => $ll . 'task.import.description',
        'value' => ImportTask::class,
        'icon' => 'ext-pxasocialfeed-wizard-icon',
        'group' => 'pxa_social_feed',
    ],
    '--div--;core.form.tabs:general,tasktype,task_group,description,
        pxasocialfeed_run_all_configs,pxasocialfeed_configs,
        pxasocialfeed_receiver_email,pxasocialfeed_sender_email,
     --div--;core.form.tabs:timing,--palette--;;execution,
     --div--;core.form.tabs:access,disable,
     --div--;core.form.tabs:extended',
    [],
    '',
    'tx_scheduler_task',
);
