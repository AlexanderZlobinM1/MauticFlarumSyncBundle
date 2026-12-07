<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

final class Version_1_0_6 extends AbstractMigration
{
    private ?string $detectedPrefix = null;

    /** @var array<string, string> */
    private array $sourceTables = [];

    protected function isApplicable(Schema $schema): bool
    {
        $prefix = $this->detectPrefix($schema);
        $this->detectedPrefix = $prefix;

        if ('' === $prefix) {
            return false;
        }

        $legacyTables = ['flarum_sync_map', 'flarum_sync_state', 'flarum_sync_runs'];
        $sourceTables = [];

        foreach ($legacyTables as $table) {
            if ($schema->hasTable($prefix.$table)) {
                return false;
            }

            $source = $this->findTable($schema, $table) ?? $this->findTable($schema, $prefix.$table);
            if (null === $source) {
                return false;
            }

            $sourceTables[$table] = $source;
        }

        $this->sourceTables = $sourceTables;

        return true;
    }

    protected function up(): void
    {
        if (null === $this->detectedPrefix || '' === $this->detectedPrefix) {
            return;
        }

        $quote = static fn (string $table): string => '`'.str_replace('`', '``', $table).'`';
        $renames = [];
        foreach ($this->sourceTables as $table => $source) {
            $renames[] = $quote($source).' TO '.$quote($this->detectedPrefix.$table);
        }

        $this->addSql('RENAME TABLE '.implode(', ', $renames));
    }

    private function detectPrefix(Schema $schema): string
    {
        foreach ($schema->getTableNames() as $table) {
            $normalized = $this->normalizeTableName($table);
            if (str_ends_with($normalized, '_plugins')) {
                return substr($normalized, 0, -strlen('plugins'));
            }
        }

        return '';
    }

    private function findTable(Schema $schema, string $normalizedName): ?string
    {
        foreach ($schema->getTableNames() as $table) {
            if ($normalizedName === $this->normalizeTableName($table)) {
                return $table;
            }
        }

        return null;
    }

    private function normalizeTableName(string $table): string
    {
        $separator = strrpos($table, '.');

        return false === $separator ? $table : substr($table, $separator + 1);
    }
}
