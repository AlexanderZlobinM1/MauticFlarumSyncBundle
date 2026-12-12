<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumAuthException;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumPermissionException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use PHPUnit\Framework\TestCase;

final class FlarumClientTest extends TestCase
{
    public function testUsersAreReadFromJsonApiWithStablePaginationAndNullableLastSeenAt(): void
    {
        $requestUrl = null;
        $requestOptions = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requestUrl, &$requestOptions): MockResponse {
            $requestUrl = $url;
            $requestOptions = $options;

            return new MockResponse((string) json_encode([
            'data' => [[
                'type'       => 'users',
                'id'         => '42',
                'attributes' => [
                    'email'       => 'user@example.test',
                    'displayName' => 'Example User',
                    'username'    => 'example',
                    'lastSeenAt'  => null,
                    'password'    => 'must-not-be-read',
                ],
            ]],
            'links' => ['next' => 'https://forum.example.test/api/users?page[offset]=43'],
            ], JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = (new FlarumClient($http))->withSettings([
            'base_url'    => 'https://forum.example.test',
            'auth_method' => 'api_key',
            'token'       => 'unit-token',
            'timeout'     => 20,
            'verify_tls'  => true,
            'retries'     => 0,
        ]);

        $page = $client->fetchUsers(10, 100);

        self::assertCount(1, $page->users);
        self::assertSame('42', $page->users[0]->id);
        self::assertNull($page->users[0]->lastSeenAt);
        self::assertTrue($page->hasMore);
        self::assertSame('Authorization: Token unit-token', $requestOptions['normalized_headers']['authorization'][0]);
        self::assertStringContainsString('page[limit]=50', (string) $requestUrl);
        self::assertStringContainsString('page[offset]=10', (string) $requestUrl);
        self::assertStringContainsString('sort=username', (string) $requestUrl);
    }

    public function testAuthenticationAndPermissionFailuresAreTypedWithoutResponseBody(): void
    {
        $authClient = (new FlarumClient(new MockHttpClient(new MockResponse('secret response body', ['http_code' => 401]))))->withSettings([
            'base_url' => 'https://forum.example.test', 'retries' => 0,
        ]);
        $permissionClient = (new FlarumClient(new MockHttpClient(new MockResponse('secret response body', ['http_code' => 403]))))->withSettings([
            'base_url' => 'https://forum.example.test', 'retries' => 0,
        ]);

        try {
            $authClient->testConnection();
            self::fail('Expected an authentication exception.');
        } catch (FlarumAuthException $exception) {
            self::assertStringNotContainsString('secret response body', $exception->getMessage());
        }

        try {
            $permissionClient->testConnection();
            self::fail('Expected a permission exception.');
        } catch (FlarumPermissionException $exception) {
            self::assertStringNotContainsString('secret response body', $exception->getMessage());
        }
    }
}
