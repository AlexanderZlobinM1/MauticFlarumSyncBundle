<?php

declare(strict_types=1);

use MauticPlugin\MauticFlarumSyncBundle\Controller\FlarumSyncController;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;

return [
    'name'         => 'Flarum Sync',
    'description'  => 'Synchronizes Flarum users into Mautic contacts with safe, resumable batches.',
    'version'      => '1.0.11',
    'author'       => 'Alexander Zlobin',
    'license'      => 'GPL-3.0-or-later',
    'homepage'     => 'https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle',
    'routes'       => [
        'main' => [
            'mautic_flarum_sync_index' => [
                'path'       => '/flarum-sync',
                'controller' => FlarumSyncController::class.'::indexAction',
                'method'     => 'GET',
            ],
            'mautic_flarum_sync_test_connection' => [
                'path'       => '/flarum-sync/test-connection',
                'controller' => FlarumSyncController::class.'::testConnectionAction',
                'method'     => 'POST',
            ],
            'mautic_flarum_sync_run' => [
                'path'       => '/flarum-sync/run',
                'controller' => FlarumSyncController::class.'::runAction',
                'method'     => 'POST',
            ],
        ],
    ],
    'services'     => [
        'integrations' => [
            'mautic.integration.flarumsync' => [
                'class'     => FlarumSyncIntegration::class,
                'arguments' => [
                    'event_dispatcher',
                    'mautic.helper.cache_storage',
                    'doctrine.orm.entity_manager',
                    'request_stack',
                    'router',
                    'translator',
                    'logger',
                    'mauticflarumsyncbundle.helper.encryption',
                    'mautic.lead.model.lead',
                    'mautic.lead.model.company',
                    'mautic.helper.paths',
                    'mautic.core.model.notification',
                    'mautic.lead.model.field',
                    'mautic.plugin.model.integration_entity',
                    'mautic.lead.model.dnc',
                    'mautic.lead.field.fields_with_unique_identifier',
                ],
            ],
        ],
    ],
];
