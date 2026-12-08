<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncSettings;
use PHPUnit\Framework\TestCase;

final class FlarumSyncSettingsTest extends TestCase
{
    public function testSettingsAreBoundedAndOnlyAllowKnownSourceFields(): void
    {
        $settings = FlarumSyncSettings::from([
            'base_url'       => ' https://forum.example.test/ ',
            'auth_method'    => 'unsupported',
            'timeout'        => 9999,
            'verify_tls'     => 'false',
            'retries'        => -2,
            'page_size'      => 0,
            'batch_size'     => 9999,
            'match_field'    => 'unknown',
            'map_email'      => 'email',
            'map_displayName'=> 'firstname',
            'map_username'   => 'nickname',
            'map_lastSeenAt' => 'last_seen_at',
            'map_password'   => 'password',
            'tag_ids'        => ['7', '8', '7'],
        ]);

        self::assertSame('https://forum.example.test/', $settings->baseUrl);
        self::assertSame('api_key', $settings->authMethod);
        self::assertSame(300, $settings->timeout);
        self::assertFalse($settings->verifyTls);
        self::assertSame(0, $settings->retries);
        self::assertSame(1, $settings->pageSize);
        self::assertSame(500, $settings->batchSize);
        self::assertSame('email', $settings->matchField);
        self::assertSame(['email' => 'email', 'displayName' => 'firstname', 'username' => 'nickname', 'lastSeenAt' => 'last_seen_at'], $settings->mapping);
        self::assertSame([7, 8], $settings->tagIds);
    }

    public function testOldSingleTagKeysAreNotRead(): void
    {
        $settings = FlarumSyncSettings::from([
            'add_tag' => true,
            'tag_id'  => 7,
        ]);

        self::assertSame([], $settings->tagIds);
    }

    public function testClientSettingsDoNotExposeMappingOrUnexpectedKeys(): void
    {
        $settings = FlarumSyncSettings::from([
            'base_url'    => 'https://forum.example.test',
            'flarum_token'=> 'unit-token',
            'map_email'   => 'email',
        ]);

        self::assertSame([
            'base_url'    => 'https://forum.example.test',
            'auth_method' => 'api_key',
            'token'       => 'unit-token',
            'timeout'     => 20,
            'verify_tls'  => true,
            'retries'     => 3,
        ], $settings->toClientArray());
    }
}
