<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Sync;

use DateTimeImmutable;
use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use MauticPlugin\MauticFlarumSyncBundle\Integration\FlarumSyncIntegration;
use MauticPlugin\MauticFlarumSyncBundle\Storage\SyncStorage;
use Psr\Log\LoggerInterface;

final class SyncService
{
    public function __construct(
        private readonly FlarumClient $client,
        private readonly ContactSynchronizer $synchronizer,
        private readonly SyncStorage $storage,
        private readonly IntegrationHelper $integrationHelper,
        private readonly SyncRunLock $lock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<string, mixed> */
    public function run(string $mode = 'resume', bool $dryRun = false, ?int $limit = null, bool $resetCheckpoint = false): array
    {
        if (!in_array($mode, ['resume', 'full'], true)) {
            throw new FlarumSyncException('Sync mode must be resume or full.');
        }
        if (!$this->lock->acquire()) {
            throw new FlarumSyncException('Another Flarum sync run is already in progress.');
        }

        $runId = null;
        $result = [
            'status' => $dryRun ? 'dry_run' : 'running',
            'mode' => $mode,
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => 0,
            'tags_added' => 0,
            'checkpoint_offset' => 0,
            'completed_pass' => false,
            'error' => null,
        ];
        try {
            $integration = $this->integrationHelper->getIntegrationObject(FlarumSyncIntegration::NAME);
            if (!$integration instanceof FlarumSyncIntegration) {
                throw new FlarumSyncException('Flarum Sync integration is not configured.');
            }
            $settings = $integration->getSyncSettings();
            if ('' === $settings->baseUrl || ('none' !== $settings->authMethod && '' === $settings->token)) {
                throw new FlarumSyncException('Flarum base URL or authentication token is missing.');
            }
            if ('' === ($settings->mapping[$settings->matchField] ?? '')) {
                throw new FlarumSyncException('The selected Flarum match field has no Mautic mapping.');
            }
            if ($settings->addTag && null === $settings->tagId) {
                throw new FlarumSyncException('Adding a tag is enabled, but no existing Mautic tag is selected.');
            }
            if ($resetCheckpoint && !$dryRun) {
                $this->storage->resetCheckpoint();
            }

            $state        = $this->storage->state();
            $offset       = 'full' === $mode ? 0 : (int) ($state['checkpoint_offset'] ?? 0);
            $passStarted  = 'full' === $mode || null === ($state['pass_started_at'] ?? null)
                ? new DateTimeImmutable()
                : new DateTimeImmutable((string) $state['pass_started_at']);
            // Resume runs are bounded by the configured run batch unless the
            // operator supplies --limit. A full run intentionally scans the
            // complete ordered collection so that it can mark a pass complete.
            $remaining = null === $limit
                ? ('resume' === $mode ? $settings->batchSize : null)
                : max(0, $limit);
            $runId        = $this->storage->startRun(['mode' => $dryRun ? 'dry-run' : $mode]);
            $result['checkpoint_offset'] = $offset;

            if (0 === $remaining) {
                $result['status'] = 'partial';

                return $this->finish($runId, $result, $dryRun);
            }

            $client = $this->client->withSettings($settings->toClientArray());
            while (true) {
                $pageLimit = null === $remaining ? $settings->pageSize : max(1, min($settings->pageSize, $remaining));
                $page      = $client->fetchUsers($offset, $pageLimit);
                if ([] === $page->users) {
                    $result['completed_pass'] = true;
                    $result['status']         = $dryRun ? 'dry_run' : 'completed';
                    if (!$dryRun) {
                        $this->storage->checkpoint(0, null, $passStarted, new DateTimeImmutable());
                    }
                    break;
                }

                foreach ($page->users as $user) {
                    try {
                        $outcome = $this->synchronizer->synchronize($user, $settings, $dryRun);
                        ++$result['processed'];
                        $key = $outcome['status'];
                        if ('created' === $key) {
                            ++$result['created'];
                        } elseif (in_array($key, ['updated', 'tagged'], true)) {
                            ++$result['updated'];
                        } elseif (in_array($key, ['skipped', 'unchanged'], true)) {
                            ++$result['skipped'];
                        } elseif (in_array($key, ['ambiguous', 'error'], true)) {
                            ++$result['errors'];
                        }
                        if (!empty($outcome['tag_added'])) {
                            ++$result['tags_added'];
                        }
                    } catch (\Throwable $exception) {
                        ++$result['errors'];
                        $this->logger->error('Flarum user sync failed.', ['exception_class' => $exception::class, 'message' => $this->safeError($exception)]);
                        // Do not move the checkpoint past an unconfirmed user.
                        // The next run retries this user after the operator has
                        // corrected the transient or data problem.
                        throw $exception;
                    }

                    ++$offset;
                    $result['checkpoint_offset'] = $offset;
                    if (!$dryRun) {
                        $this->storage->checkpoint($offset, $user->id, $passStarted);
                    }
                    if (null !== $remaining && --$remaining <= 0) {
                        $result['status'] = 'partial';
                        return $this->finish($runId, $result, $dryRun);
                    }
                }

                if (!$page->hasMore || count($page->users) < $pageLimit) {
                    $result['completed_pass'] = true;
                    $result['status']         = $dryRun ? 'dry_run' : 'completed';
                    if (!$dryRun) {
                        $this->storage->checkpoint(0, null, $passStarted, new DateTimeImmutable());
                    }
                    break;
                }
            }

            return $this->finish($runId, $result, $dryRun);
        } catch (\Throwable $exception) {
            $result['status'] = 'failed';
            $result['error']  = $this->safeError($exception);
            if (null !== $runId) {
                $this->finish($runId, $result, $dryRun);
            }
            if (!$dryRun) {
                $this->storage->finishRunState('failed', $result['error']);
            }
            throw new FlarumSyncException($result['error'], 0, $exception);
        } finally {
            $this->lock->release();
        }
    }

    /** @param array<string, mixed> $result @return array<string, mixed> */
    private function finish(?int $runId, array $result, bool $dryRun): array
    {
        if (null !== $runId) {
            $this->storage->finishRun($runId, [
                'status'            => $result['status'],
                'processed'         => $result['processed'],
                'created'           => $result['created'],
                'updated'           => $result['updated'],
                'skipped'           => $result['skipped'],
                'errors'            => $result['errors'],
                'tags_added'        => $result['tags_added'],
                'checkpoint_offset' => $result['checkpoint_offset'],
                'error_message'     => $result['error'],
            ]);
        }
        if (!$dryRun) {
            $this->storage->finishRunState((string) $result['status'], $result['error']);
        }

        return $result;
    }

    private function safeError(\Throwable $exception): string
    {
        $message = trim($exception->getMessage());
        $message = preg_replace('/(?:Token|Bearer)\s+[A-Za-z0-9._~+\/-]+/i', 'Token [redacted]', $message) ?? $message;
        $message = preg_replace('/(?:password|secret|api[_ -]?key)\s*[:=]\s*[^\s,;]+/i', '$1=[redacted]', $message) ?? $message;

        return '' === $message ? 'Flarum sync failed.' : mb_substr($message, 0, 1000);
    }
}
