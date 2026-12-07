<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

/** Doctrine metadata creates the run history table on a fresh plugin install. */
class SyncRun
{
    private ?int $id = null;
    private string $mode;
    private string $status;
    private \DateTimeImmutable $startedAt;
    private ?\DateTimeImmutable $completedAt = null;
    private int $processed = 0;
    private int $created = 0;
    private int $updated = 0;
    private int $skipped = 0;
    private int $errors = 0;
    private int $tagsAdded = 0;
    private int $checkpointOffset = 0;
    private ?string $errorMessage = null;

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable('flarum_sync_runs')
            ->addIndex(['status'], 'idx_flarum_sync_run_status')
            ->addIndex(['started_at'], 'idx_flarum_sync_run_started');

        $builder->addId();
        $builder->createField('mode', Types::STRING)
            ->length(16)
            ->build();
        $builder->createField('status', Types::STRING)
            ->length(32)
            ->build();
        $builder->createField('startedAt', Types::DATETIME_IMMUTABLE)
            ->columnName('started_at')
            ->build();
        $builder->createField('completedAt', Types::DATETIME_IMMUTABLE)
            ->columnName('completed_at')
            ->nullable()
            ->build();
        foreach (['processed', 'created', 'updated', 'skipped', 'errors', 'tagsAdded', 'checkpointOffset'] as $field) {
            $column = preg_replace_callback('/[A-Z]/', static fn (array $match): string => '_'.strtolower($match[0]), $field);
            $builder->createField($field, Types::INTEGER)
                ->columnName((string) $column)
                ->option('unsigned', true)
                ->build();
        }
        $builder->createField('errorMessage', Types::TEXT)
            ->columnName('error_message')
            ->nullable()
            ->build();
    }
}
