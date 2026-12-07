<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Storage;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;

class SyncStorage
{
    private const MAP_TABLE   = 'flarum_sync_map';
    private const STATE_TABLE = 'flarum_sync_state';
    private const RUN_TABLE   = 'flarum_sync_runs';

    public function __construct(private readonly Connection $connection, private readonly string $tablePrefix)
    {
    }

    /** @return array<string, mixed>|null */
    public function findMapping(string $flarumUserId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM '.$this->table(self::MAP_TABLE).' WHERE flarum_user_id = ?',
            [$flarumUserId]
        );

        return false === $row ? null : $row;
    }

    /** @param array<string, mixed> $mapping */
    public function saveMapping(array $mapping): void
    {
        $existing = $this->findMapping((string) $mapping['flarum_user_id']);
        if (null === $existing) {
            $this->connection->insert($this->table(self::MAP_TABLE), $mapping);

            return;
        }

        $id = (int) $existing['id'];
        unset($mapping['flarum_user_id']);
        $this->connection->update($this->table(self::MAP_TABLE), $mapping, ['id' => $id]);
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.$this->table(self::STATE_TABLE).' WHERE id = 1');

        return false === $row ? [
            'id'                    => 1,
            'checkpoint_offset'     => 0,
            'checkpoint_user_id'    => null,
            'pass_started_at'       => null,
            'completed_pass_at'     => null,
            'last_run_at'           => null,
            'last_status'           => null,
            'last_error'            => null,
        ] : $row;
    }

    public function checkpoint(int $offset, ?string $userId, ?DateTimeImmutable $passStartedAt, ?DateTimeImmutable $completedAt = null): void
    {
        $values = [
            'checkpoint_offset'  => $offset,
            'checkpoint_user_id' => $userId,
            'pass_started_at'    => $passStartedAt?->format('Y-m-d H:i:s'),
            'completed_pass_at'  => $completedAt?->format('Y-m-d H:i:s'),
        ];
        $this->upsertState($values);
    }

    public function finishRunState(string $status, ?string $error = null): void
    {
        $this->upsertState([
            'last_run_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'last_status' => $status,
            'last_error'  => $error,
        ]);
    }

    public function resetCheckpoint(): void
    {
        $this->upsertState([
            'checkpoint_offset'  => 0,
            'checkpoint_user_id' => null,
            'pass_started_at'    => null,
            'completed_pass_at'  => null,
        ]);
    }

    /** @param array<string, mixed> $run */
    public function startRun(array $run): int
    {
        $run += [
            'mode'              => 'resume',
            'status'            => 'running',
            'started_at'        => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'completed_at'      => null,
            'processed'         => 0,
            'created'           => 0,
            'updated'           => 0,
            'skipped'           => 0,
            'errors'            => 0,
            'tags_added'        => 0,
            'checkpoint_offset' => 0,
            'error_message'     => null,
        ];
        $this->connection->insert($this->table(self::RUN_TABLE), $run);

        return (int) $this->connection->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function finishRun(int $runId, array $values): void
    {
        $values['completed_at'] = $values['completed_at'] ?? (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $this->connection->update($this->table(self::RUN_TABLE), $values, ['id' => $runId]);
    }

    /** @return list<array<string, mixed>> */
    public function recentRuns(int $limit = 20): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, mode, status, started_at, completed_at, processed, created, updated, skipped, errors, tags_added, checkpoint_offset, error_message FROM '.$this->table(self::RUN_TABLE).' ORDER BY id DESC LIMIT '.max(1, min(100, $limit))
        );
    }

    /** @return array<string, mixed> */
    public function dashboardSummary(): array
    {
        $state = $this->state();
        $last  = $this->connection->fetchAssociative('SELECT * FROM '.$this->table(self::RUN_TABLE).' ORDER BY id DESC LIMIT 1');

        return [
            'state' => $state,
            'last_run' => false === $last ? null : $last,
            'recent_runs' => $this->recentRuns(),
        ];
    }

    private function upsertState(array $values): void
    {
        $existing = $this->connection->fetchOne('SELECT id FROM '.$this->table(self::STATE_TABLE).' WHERE id = 1');
        if (false === $existing) {
            $this->connection->insert($this->table(self::STATE_TABLE), ['id' => 1] + $values);

            return;
        }

        $this->connection->update($this->table(self::STATE_TABLE), $values, ['id' => 1]);
    }

    private function table(string $name): string
    {
        $prefix = preg_match('/^[A-Za-z0-9_]*$/', $this->tablePrefix) ? $this->tablePrefix : '';

        return $prefix.$name;
    }
}
