<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

final class Version_1_0_1 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $table = $this->concatPrefix('flarum_sync_runs');

        return $schema->hasTable($table) && !$schema->getTable($table)->hasColumn('tags_added');
    }

    protected function up(): void
    {
        $this->addSql("ALTER TABLE `{$this->concatPrefix('flarum_sync_runs')}` ADD `tags_added` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `errors`");
    }
}
