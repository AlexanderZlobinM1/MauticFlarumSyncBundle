<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncSettings;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use MauticPlugin\MauticFlarumSyncBundle\Sync\ContactSynchronizer;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncRunLock;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SyncServiceDryRunTest extends TestCase
{
    public function testSmallDryRunDoesNotWriteContactMappingOrCheckpoint(): void
    {
        $http = new MockHttpClient(new MockResponse((string) json_encode([
            'data' => [[
                'id'         => 'flarum-1',
                'attributes' => [
                    'email'       => 'user@example.test',
                    'displayName' => 'Example User',
                    'username'    => 'example',
                    'lastSeenAt'  => null,
                ],
            ]],
            'links' => ['next' => null],
        ], JSON_THROW_ON_ERROR)));

        $integration = $this->createMock(FlarumSyncIntegration::class);
        $integration->method('getSyncSettings')->willReturn(FlarumSyncSettings::from([
            'base_url'    => 'https://forum.example.test',
            'auth_method' => 'none',
            'page_size'   => 1,
            'batch_size'  => 1,
            'map_email'   => 'email',
            'add_tag'     => true,
            'tag_id'      => 7,
        ]));

        $integrationHelper = $this->createMock(IntegrationHelper::class);
        $integrationHelper->method('getIntegrationObject')->willReturn($integration);

        $synchronizer = $this->createMock(ContactSynchronizer::class);
        $synchronizer->expects(self::once())
            ->method('synchronize')
            ->with(self::anything(), self::isInstanceOf(FlarumSyncSettings::class), true)
            ->willReturn(['status' => 'created', 'contact_id' => null, 'hash' => 'dry-run-hash', 'error' => null, 'tag_added' => true]);

        $storage = $this->createMock(SyncStorage::class);
        $storage->expects(self::once())->method('state')->willReturn([
            'checkpoint_offset' => 0,
            'pass_started_at'   => null,
        ]);
        $storage->expects(self::once())->method('startRun')->willReturn(1);
        $storage->expects(self::once())->method('finishRun')->with(
            1,
            self::callback(static fn (array $values): bool => 1 === $values['tags_added'])
        );
        $storage->expects(self::never())->method('checkpoint');
        $storage->expects(self::never())->method('resetCheckpoint');
        $storage->expects(self::never())->method('finishRunState');

        $lock = $this->createMock(SyncRunLock::class);
        $lock->expects(self::once())->method('acquire')->willReturn(true);
        $lock->expects(self::once())->method('release');

        $service = new SyncService(
            new FlarumClient($http),
            $synchronizer,
            $storage,
            $integrationHelper,
            $lock,
            new NullLogger(),
        );

        $result = $service->run('resume', true, 1);

        self::assertSame('partial', $result['status']);
        self::assertSame(1, $result['processed']);
        self::assertSame(1, $result['created']);
        self::assertSame(1, $result['tags_added']);
        self::assertSame(1, $result['checkpoint_offset']);
    }
}
