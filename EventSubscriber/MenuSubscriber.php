<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\EventSubscriber;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\MenuEvent;
use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class MenuSubscriber implements EventSubscriberInterface
{
    public function __construct(private IntegrationHelper $integrationHelper)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [CoreEvents::BUILD_MENU => ['onBuildMenu', 1000]];
    }

    public function onBuildMenu(MenuEvent $event): void
    {
        if ('main' !== $event->getType()) {
            return;
        }
        $integration = $this->integrationHelper->getIntegrationObject(FlarumSyncIntegration::NAME);
        if (!$integration instanceof FlarumSyncIntegration) {
            return;
        }
        $settings = $integration->getIntegrationSettings();
        if (!$settings || (method_exists($settings, 'getIsPublished') && !$settings->getIsPublished())) {
            return;
        }

        $event->addMenuItems([
            'priority' => 20,
            'items'    => [
                'flarum_sync.menu' => [
                    'route'     => 'mautic_flarum_sync_index',
                    'iconClass' => 'ri-arrow-left-right-line',
                    'access'    => 'admin',
                    'priority'  => 20,
                ],
            ],
        ]);
    }
}
