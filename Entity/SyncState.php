<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

/** Doctrine metadata creates the checkpoint table on a fresh plugin install. */
class SyncState
{
    private int $id;
    private int $checkpointOffset = 0;
    private ?string $checkpointUserId = null;
    private ?\DateTimeImmutable $passStartedAt = null;
    private ?\DateTimeImmutable $completedPassAt = null;
    private ?\DateTimeImmutable $lastRunAt = null;
    private ?string $lastStatus = null;
    private ?string $lastError = null;

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable('flarum_sync_state');

        $builder->createField('id', Types::SMALLINT)
            ->option('unsigned', true)
            ->makePrimaryKey()
            ->build();
        $builder->createField('checkpointOffset', Types::INTEGER)
            ->columnName('checkpoint_offset')
            ->option('unsigned', true)
            ->build();
        $builder->createField('checkpointUserId', Types::STRING)
            ->columnName('checkpoint_user_id')
            ->length(191)
            ->nullable()
            ->build();
        $builder->createField('passStartedAt', Types::DATETIME_IMMUTABLE)
            ->columnName('pass_started_at')
            ->nullable()
            ->build();
        $builder->createField('completedPassAt', Types::DATETIME_IMMUTABLE)
            ->columnName('completed_pass_at')
            ->nullable()
            ->build();
        $builder->createField('lastRunAt', Types::DATETIME_IMMUTABLE)
            ->columnName('last_run_at')
            ->nullable()
            ->build();
        $builder->createField('lastStatus', Types::STRING)
            ->columnName('last_status')
            ->length(32)
            ->nullable()
            ->build();
        $builder->createField('lastError', Types::TEXT)
            ->columnName('last_error')
            ->nullable()
            ->build();
    }
}
