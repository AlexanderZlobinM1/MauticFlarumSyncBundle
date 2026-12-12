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
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SyncServiceDryRunTest extends TestCase
{
    #[TestWith([1])]
    #[TestWith([2])]
    public function testSmallDryRunFollowsShortPagesWithoutWritingContactsOrCheckpoint(int $limit): void
    {
        $offsets = [];
        $http = new MockHttpClient(static function (string $method, string $url) use ($limit, &$offsets): MockResponse {
            $offset = count($offsets);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            self::assertSame('GET', $method);
            self::assertSame((string) ($limit - $offset), $query['page']['limit']);
            self::assertSame((string) $offset, $query['page']['offset']);
            self::assertSame('username', $query['sort']);
            $offsets[] = $offset;

            return new MockResponse(json_encode([
                'data' => [[
                    'id' => 'flarum-'.$offset,
                    'attributes' => [
                        'email' => 'user@example.test',
                        'displayName' => 'Example User',
                        'username' => 'example'.$offset,
                        'lastSeenAt' => null,
                    ],
                ]],
                'links' => ['next' => 0 === $offset && $limit > 1 ? 'https://forum.example.test/api/users?page[offset]=1' : null],
            ], JSON_THROW_ON_ERROR));
        });

        $integration = $this->createMock(FlarumSyncIntegration::class);
        $integration->method('getSyncSettings')->willReturn(FlarumSyncSettings::from([
            'base_url'    => 'https://forum.example.test',
            'auth_method' => 'none',
            'page_size'   => 50,
            'batch_size'  => 50,
            'map_email'   => 'flarumemail',
            'map_username'=> 'flarumnickname',
            'map_displayName' => null,
            'tag_ids'     => [7, 8],
        ]));

        $integrationHelper = $this->createMock(IntegrationHelper::class);
        $integrationHelper->method('getIntegrationObject')->willReturn($integration);

        $synchronizer = $this->createMock(ContactSynchronizer::class);
        $synchronizer->expects(self::exactly($limit))
            ->method('synchronize')
            ->with(self::anything(), self::callback(static fn (FlarumSyncSettings $settings): bool =>
                ['email' => 'flarumemail', 'displayName' => '', 'username' => 'flarumnickname', 'lastSeenAt' => ''] === $settings->mapping
            ), true)
            ->willReturn(['status' => 'created', 'contact_id' => null, 'hash' => 'dry-run-hash', 'error' => null, 'tags_added' => 2]);

        $storage = $this->createMock(SyncStorage::class);
        $storage->expects(self::once())->method('state')->willReturn([
            'checkpoint_offset' => 0,
            'pass_started_at'   => null,
        ]);
        $storage->expects(self::once())->method('startRun')->willReturn(1);
        $storage->expects(self::once())->method('finishRun')->with(
            1,
            self::callback(static fn (array $values): bool => 2 * $limit === $values['tags_added'])
        );
        $storage->expects(self::never())->method('saveMapping');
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

        $result = $service->run('resume', true, $limit);

        self::assertSame('partial', $result['status']);
        self::assertSame($limit, $result['processed']);
        self::assertSame($limit, $result['created']);
        self::assertSame(2 * $limit, $result['tags_added']);
        self::assertSame($limit, $result['checkpoint_offset']);
        self::assertSame(range(0, $limit - 1), $offsets);
    }
}
