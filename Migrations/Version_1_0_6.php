<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

final class Version_1_0_6 extends AbstractMigration
{
    private ?string $detectedPrefix = null;

    protected function isApplicable(Schema $schema): bool
    {
        $prefix = $this->detectPrefix($schema);
        $this->detectedPrefix = $prefix;

        if ('' === $prefix) {
            return false;
        }

        $legacyTables = ['flarum_sync_map', 'flarum_sync_state', 'flarum_sync_runs'];

        foreach ($legacyTables as $table) {
            if (!$schema->hasTable($table) || $schema->hasTable($prefix.$table)) {
                return false;
            }
        }

        return true;
    }

    protected function up(): void
    {
        if (null === $this->detectedPrefix || '' === $this->detectedPrefix) {
            return;
        }

        $prefix = $this->detectedPrefix;
        $this->addSql(
            'RENAME TABLE '
            .'`flarum_sync_map` TO `'.$prefix.'flarum_sync_map`, '
            .'`flarum_sync_state` TO `'.$prefix.'flarum_sync_state`, '
            .'`flarum_sync_runs` TO `'.$prefix.'flarum_sync_runs`'
        );
    }

    private function detectPrefix(Schema $schema): string
    {
        foreach ($schema->getTableNames() as $table) {
            if (str_ends_with($table, '_plugins')) {
                return substr($table, 0, -strlen('plugins'));
            }
        }

        return '';
    }
}
