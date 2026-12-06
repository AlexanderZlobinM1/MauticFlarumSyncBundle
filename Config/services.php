<?php

declare(strict_types=1);

use Mautic\CoreBundle\DependencyInjection\MauticCoreExtension;
use MauticPlugin\MauticFlarumSyncBundle\Command\FlarumSyncCommand;
use MauticPlugin\MauticFlarumSyncBundle\Controller\FlarumSyncController;
use MauticPlugin\MauticFlarumSyncBundle\EventSubscriber\MenuSubscriber;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->alias('mauticflarumsyncbundle.helper.encryption', \Mautic\CoreBundle\Helper\EncryptionHelper::class);

    $services->load('MauticPlugin\\MauticFlarumSyncBundle\\', '../')
        ->exclude('../{'.implode(',', array_merge(MauticCoreExtension::DEFAULT_EXCLUDES, [
            'Assets',
            'Config',
            'DependencyInjection',
            'Migrations',
            'Resources',
            'Tests',
            'Translations',
        ])).'}');

    $services->set(SyncStorage::class)
        ->arg('$tablePrefix', param('mautic.db_table_prefix'));

    $services->set(SyncService::class)
        ->arg('$logger', service('monolog.logger.mautic'));

    $services->set(FlarumSyncCommand::class)
        ->tag('console.command')
        ->arg('$logger', service('monolog.logger.mautic'));

    $services->set(FlarumSyncController::class)
        ->tag('controller.service_arguments');

    $services->set(MenuSubscriber::class)
        ->tag('kernel.event_subscriber');

    $services->alias('mautic.flarum_sync.storage', SyncStorage::class);
};
