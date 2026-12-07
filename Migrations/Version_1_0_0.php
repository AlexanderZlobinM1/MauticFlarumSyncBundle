<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

final class Version_1_0_0 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        return !$schema->hasTable($this->concatPrefix('flarum_sync_map'))
            || !$schema->hasTable($this->concatPrefix('flarum_sync_state'))
            || !$schema->hasTable($this->concatPrefix('flarum_sync_runs'));
    }

    protected function up(): void
    {
        $prefix = $this->concatPrefix('');
        $this->addSql("CREATE TABLE IF NOT EXISTS `{$prefix}flarum_sync_map` (".
            '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'.
            '`flarum_user_id` VARCHAR(191) NOT NULL,' .
            '`mautic_contact_id` INT UNSIGNED DEFAULT NULL,' .
            '`last_synced_hash` CHAR(64) DEFAULT NULL,' .
            '`last_seen_at` DATETIME DEFAULT NULL,' .
            '`status` VARCHAR(32) NOT NULL,' .
            '`first_synced_at` DATETIME DEFAULT NULL,' .
            '`last_synced_at` DATETIME DEFAULT NULL,' .
            '`last_error` TEXT DEFAULT NULL,' .
            '`created_at` DATETIME NOT NULL,' .
            '`updated_at` DATETIME NOT NULL,' .
            'PRIMARY KEY (`id`), UNIQUE KEY `uniq_flarum_sync_user` (`flarum_user_id`), INDEX `idx_flarum_sync_contact` (`mautic_contact_id`), INDEX `idx_flarum_sync_status` (`status`)' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');
        $this->addSql("CREATE TABLE IF NOT EXISTS `{$prefix}flarum_sync_state` (".
            '`id` TINYINT UNSIGNED NOT NULL,' .
            '`checkpoint_offset` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`checkpoint_user_id` VARCHAR(191) DEFAULT NULL,' .
            '`pass_started_at` DATETIME DEFAULT NULL,' .
            '`completed_pass_at` DATETIME DEFAULT NULL,' .
            '`last_run_at` DATETIME DEFAULT NULL,' .
            '`last_status` VARCHAR(32) DEFAULT NULL,' .
            '`last_error` TEXT DEFAULT NULL,' .
            'PRIMARY KEY (`id`)' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');
        $this->addSql("CREATE TABLE IF NOT EXISTS `{$prefix}flarum_sync_runs` (".
            '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,' .
            '`mode` VARCHAR(16) NOT NULL,' .
            '`status` VARCHAR(32) NOT NULL,' .
            '`started_at` DATETIME NOT NULL,' .
            '`completed_at` DATETIME DEFAULT NULL,' .
            '`processed` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`created` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`updated` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`skipped` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`errors` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`tags_added` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`checkpoint_offset` INT UNSIGNED NOT NULL DEFAULT 0,' .
            '`error_message` TEXT DEFAULT NULL,' .
            'PRIMARY KEY (`id`), INDEX `idx_flarum_sync_run_status` (`status`), INDEX `idx_flarum_sync_run_started` (`started_at`)' .
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');
    }
}
