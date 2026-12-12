<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Helper\IntegrationHelper;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use MauticPlugin\MauticFlarumSyncBundle\Controller\FlarumSyncController;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncSettings;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use MauticPlugin\MauticFlarumSyncBundle\Sync\ContactSynchronizer;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncRunLock;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

final class FlarumSyncControllerTest extends TestCase
{
    #[DataProvider('deniedActions')]
    public function testActionDeniesUnauthorizedRequests(string $action, ?bool $administrator, bool $csrf, bool $published, string $reason): void
    {
        $storage = $this->createMock(SyncStorage::class);
        $storage->expects(self::never())->method('dashboardSummary');
        $storage->expects(self::never())->method('startRun');
        $controller = $this->controller($administrator, $published, $storage, new MockHttpClient(), $csrf);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage($reason);
        $controller->{$action}(Request::create('/', 'POST', ['_token' => 'form-token']));
    }

    public static function deniedActions(): iterable
    {
        foreach (['indexAction', 'testConnectionAction', 'runAction'] as $action) {
            yield "$action guest" => [$action, null, true, true, 'Administrator permission'];
            yield "$action regular user" => [$action, false, true, true, 'Administrator permission'];
            yield "$action disabled" => [$action, true, true, false, 'Flarum Sync is disabled'];
        }
        yield 'connection without CSRF' => ['testConnectionAction', true, false, true, 'Invalid CSRF token'];
        yield 'run without CSRF' => ['runAction', true, false, true, 'Invalid CSRF token'];
    }

    public function testAdministratorCanRenderDashboardAndRunAnExplicitOneUserDryRun(): void
    {
        $storage = $this->createMock(SyncStorage::class);
        $storage->expects(self::once())->method('dashboardSummary')->willReturn(['state' => [], 'recent_runs' => []]);
        $storage->expects(self::once())->method('startRun')->with(['mode' => 'dry-run'])->willReturn(1);
        $storage->expects(self::never())->method('saveMapping');
        $storage->expects(self::never())->method('checkpoint');
        $storage->expects(self::never())->method('resetCheckpoint');
        $requests = 0;
        $http = new MockHttpClient(static function (string $method, string $url) use (&$requests): MockResponse {
            ++$requests;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            self::assertSame('GET', $method);
            self::assertSame('1', $query['page']['limit'] ?? null);

            return new MockResponse('{"data":[{"id":"test-user","attributes":{"email":"fixture@example.test"}}],"links":{"next":null}}');
        });

        $controller = $this->controller(true, true, $storage, $http);
        $response = $controller->indexAction();
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('id="flarum-sync-run"', (string) $response->getContent());
        self::assertStringContainsString('name="_token" value="form-token"', (string) $response->getContent());
        self::assertStringContainsString("'X-CSRF-Token': window.mauticAjaxCsrf", (string) $response->getContent());
        self::assertStringNotContainsString('fixture-api-token', (string) $response->getContent());

        $request = Request::create('/', 'POST', ['_token' => 'form-token', 'limit' => '1', 'mode' => 'resume', 'dry_run' => '1']);
        self::assertSame(200, $controller->testConnectionAction($request)->getStatusCode());
        $response = $controller->runAction($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('fixture-api-token', (string) $response->getContent());
        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(1, $payload['result']['processed']);
        self::assertSame('partial', $payload['result']['status']);
        self::assertSame(2, $requests);
    }

    private function controller(?bool $administrator, bool $published, SyncStorage $storage, MockHttpClient $http, bool $validCsrf = true): FlarumSyncController
    {
        $settings = (new Integration())->setIsPublished($published);
        $integration = $this->createStub(FlarumSyncIntegration::class);
        $integration->method('getIntegrationSettings')->willReturn($settings);
        $integration->method('getSyncSettings')->willReturn(FlarumSyncSettings::from([
            'base_url' => 'https://forum.example.test',
            'flarum_token' => 'fixture-api-token',
            'map_email' => 'email',
        ]));
        $integrations = $this->createStub(IntegrationHelper::class);
        $integrations->method('getIntegrationObject')->willReturn($integration);

        $synchronizer = $this->createMock(ContactSynchronizer::class);
        if (null !== $administrator && $administrator && $published && $validCsrf) {
            $synchronizer->expects(self::once())->method('synchronize')
                ->with(self::anything(), self::anything(), true)
                ->willReturn(['status' => 'created', 'contact_id' => null, 'hash' => 'fixture', 'error' => null, 'tags_added' => 0]);
        }
        $lock = $this->createStub(SyncRunLock::class);
        $lock->method('acquire')->willReturn(true);
        $client = new FlarumClient($http);
        $sync = new SyncService($client, $synchronizer, $storage, $integrations, $lock, new NullLogger());
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('getToken')->willReturn(new CsrfToken('flarum_sync', 'form-token'));
        $csrf->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $validCsrf && 'flarum_sync' === $token->getId() && 'form-token' === $token->getValue());
        $controller = new FlarumSyncController($integrations, $storage, $client, $sync, $csrf);

        $tokens = new TokenStorage();
        if (null !== $administrator) {
            $user = (new User())->setRole((new Role())->setIsAdmin($administrator));
            $tokens->setToken(new UsernamePasswordToken($user, 'mautic', ['ROLE_USER']));
        }
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $routes = new RouteCollection();
        foreach (['mautic_flarum_sync_test_connection', 'mautic_flarum_sync_run', 'mautic_plugin_index'] as $name) {
            $routes->add($name, new Route('/'.$name));
        }
        $container->set('router', new UrlGenerator($routes, new \Symfony\Component\Routing\RequestContext()));

        $root = dirname(__DIR__, 2);
        $templates = new FilesystemLoader();
        $templates->addPath($root.'/Resources/views', 'MauticFlarumSync');
        $templates->addPath($root.'/vendor/mautic/core-lib/bundles/CoreBundle/Resources/views', 'MauticCore');
        $twig = new Environment(new ChainLoader([
            new ArrayLoader(['@MauticCore/Default/base.html.twig' => '{{ headerTitle }}{{ content|raw }}']),
            $templates,
        ]));
        $twig->addGlobal('app', ['request' => Request::create('/')]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $message): string => $message));
        $container->set('twig', $twig);
        $controller->setContainer($container);

        return $controller;
    }
}
