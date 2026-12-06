<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Controller;

use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumAuthException;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumPermissionException;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;
use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncService;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
        try {
            $summary = $this->storage->dashboardSummary();
        } catch (\Throwable $exception) {
            $summary = ['state' => [], 'last_run' => null, 'recent_runs' => [], 'storage_error' => $this->safeError($exception)];
        }

        return $this->render('@MauticFlarumSync/Sync/index.html.twig', [
            'summary'        => $summary,
            'test_url'       => $this->generateUrl('mautic_flarum_sync_test_connection'),
            'run_url'        => $this->generateUrl('mautic_flarum_sync_run'),
            'csrf_token'     => $this->csrfTokenManager->getToken('flarum_sync')->getValue(),
            'integration_url'=> $this->generateUrl('mautic_integration_config', ['integration' => FlarumSyncIntegration::NAME]),
        ]);
    }

    public function testConnectionAction(Request $request): JsonResponse
    {
        $this->assertAdmin();
        $this->assertCsrf($request);
        try {
            $integration = $this->integrationHelper->getIntegrationObject(FlarumSyncIntegration::NAME);
            if (!$integration instanceof FlarumSyncIntegration) {
                throw new FlarumSyncException('Flarum Sync integration is not configured.');
            }
            $this->client->withSettings($integration->getSyncSettings()->toClientArray())->testConnection();

            return new JsonResponse(['ok' => true, 'message' => 'Flarum connection succeeded.']);
        } catch (FlarumAuthException|FlarumPermissionException|FlarumSyncException $exception) {
            return new JsonResponse(['ok' => false, 'message' => $this->safeError($exception)], Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $exception) {
            return new JsonResponse(['ok' => false, 'message' => $this->safeError($exception)], Response::HTTP_BAD_REQUEST);
        }
    }

    public function runAction(Request $request): JsonResponse
    {
        $this->assertAdmin();
        $this->assertCsrf($request);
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
        if (!$this->isGranted('admin')) {
            throw $this->createAccessDeniedException('Administrator permission is required.');
        }
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid('flarum_sync', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function safeError(\Throwable $exception): string
    {
        $message = trim($exception->getMessage());
        $message = preg_replace('/(?:Token|Bearer)\s+[A-Za-z0-9._~+\/-]+/i', 'Token [redacted]', $message) ?? $message;
        $message = preg_replace('/(?:password|secret|api[_ -]?key)\s*[:=]\s*[^\s,;]+/i', '$1=[redacted]', $message) ?? $message;

        return '' === $message ? 'Flarum request failed.' : mb_substr($message, 0, 1000);
    }
}
