<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

/** Doctrine metadata creates the mapping table on a fresh plugin install. */
class SyncMapping
{
    private ?int $id = null;
    private string $flarumUserId;
    private ?int $mauticContactId = null;
    private ?string $lastSyncedHash = null;
    private ?\DateTimeImmutable $lastSeenAt = null;
    private string $status;
    private ?\DateTimeImmutable $firstSyncedAt = null;
    private ?\DateTimeImmutable $lastSyncedAt = null;
    private ?string $lastError = null;
    private \DateTimeImmutable $createdAt;
    private \DateTimeImmutable $updatedAt;

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable('flarum_sync_map')
            ->addUniqueConstraint(['flarum_user_id'], 'uniq_flarum_sync_user')
            ->addIndex(['mautic_contact_id'], 'idx_flarum_sync_contact')
            ->addIndex(['status'], 'idx_flarum_sync_status');

        $builder->addId();
        $builder->createField('flarumUserId', Types::STRING)
            ->columnName('flarum_user_id')
            ->length(191)
            ->build();
        $builder->createField('mauticContactId', Types::INTEGER)
            ->columnName('mautic_contact_id')
            ->option('unsigned', true)
            ->nullable()
            ->build();
        $builder->createField('lastSyncedHash', Types::STRING)
            ->columnName('last_synced_hash')
            ->length(64)
            ->nullable()
            ->build();
        $builder->createField('lastSeenAt', Types::DATETIME_IMMUTABLE)
            ->columnName('last_seen_at')
            ->nullable()
            ->build();
        $builder->createField('status', Types::STRING)
            ->length(32)
            ->build();
        $builder->createField('firstSyncedAt', Types::DATETIME_IMMUTABLE)
            ->columnName('first_synced_at')
            ->nullable()
            ->build();
        $builder->createField('lastSyncedAt', Types::DATETIME_IMMUTABLE)
            ->columnName('last_synced_at')
            ->nullable()
            ->build();
        $builder->createField('lastError', Types::TEXT)
            ->columnName('last_error')
            ->nullable()
            ->build();
        $builder->createField('createdAt', Types::DATETIME_IMMUTABLE)
            ->columnName('created_at')
            ->build();
        $builder->createField('updatedAt', Types::DATETIME_IMMUTABLE)
            ->columnName('updated_at')
            ->build();
    }
}
