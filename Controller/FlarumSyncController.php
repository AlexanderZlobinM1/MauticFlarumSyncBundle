<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Controller;

use Mautic\PluginBundle\Helper\IntegrationHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncService;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

final class FlarumSyncController extends AbstractController
{
    public function __construct(
        private readonly IntegrationHelper $integrationHelper,
        private readonly SyncStorage $storage,
        private readonly FlarumClient $client,
        private readonly SyncService $syncService,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public function indexAction(): Response
    {
        $this->assertAdmin();
        $this->requirePublishedIntegration();
        try {
            $summary = $this->storage->dashboardSummary();
        } catch (\Throwable) {
            $summary = ['state' => [], 'last_run' => null, 'recent_runs' => [], 'storage_error' => true];
        }

        return $this->render('@MauticFlarumSync/Sync/index.html.twig', [
            'summary'        => $summary,
            'test_url'       => $this->generateUrl('mautic_flarum_sync_test_connection'),
            'run_url'        => $this->generateUrl('mautic_flarum_sync_run'),
            'csrf_token'     => $this->csrfTokenManager->getToken('flarum_sync')->getValue(),
            'integration_url'=> $this->generateUrl('mautic_plugin_index'),
        ]);
    }

    public function testConnectionAction(Request $request): JsonResponse
    {
        $this->assertAdmin();
        $this->assertCsrf($request);
        $integration = $this->requirePublishedIntegration();
        try {
            $this->client->withSettings($integration->getSyncSettings()->toClientArray())->testConnection();

            return new JsonResponse(['ok' => true, 'message' => 'Flarum connection succeeded.']);
        } catch (\Throwable $exception) {
            return new JsonResponse(['ok' => false, 'message' => $this->safeError($exception)], Response::HTTP_BAD_REQUEST);
        }
    }

    public function runAction(Request $request): JsonResponse
    {
        $this->assertAdmin();
        $this->assertCsrf($request);
        $this->requirePublishedIntegration();
        $mode = $request->request->get('mode', 'resume');
        $limit = $request->request->get('limit');
        try {
            $result = $this->syncService->run(
                'full' === $mode ? 'full' : 'resume',
                $request->request->getBoolean('dry_run'),
                is_numeric($limit) && (int) $limit > 0 ? (int) $limit : null,
                $request->request->getBoolean('reset_checkpoint'),
            );

            return new JsonResponse(['ok' => true, 'result' => $result]);
        } catch (\Throwable $exception) {
            return new JsonResponse(['ok' => false, 'message' => $this->safeError($exception)], Response::HTTP_BAD_REQUEST);
        }
    }

    private function assertAdmin(): void
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->isAdmin()) {
            throw $this->createAccessDeniedException('Administrator permission is required.');
        }
    }

    private function requirePublishedIntegration(): FlarumSyncIntegration
    {
        $integration = $this->integrationHelper->getIntegrationObject(FlarumSyncIntegration::NAME);
        if (!$integration instanceof FlarumSyncIntegration || !$integration->getIntegrationSettings()?->getIsPublished()) {
            throw $this->createAccessDeniedException('Flarum Sync is disabled.');
        }

        return $integration;
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('flarum_sync', (string) $request->request->get('_token')))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function safeError(\Throwable $exception): string
    {
        return $exception instanceof FlarumSyncException ? $exception->getMessage() : 'Flarum request failed.';
    }
}
