<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

final class Version_1_0_8 extends AbstractMigration
{
    private string $detectedPrefix = '';

    /** @var array<string, list<string>> */
    private array $variants = [];

    protected function isApplicable(Schema $schema): bool
    {
        $tables = $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA = DATABASE()'
        );
        $this->detectedPrefix = $this->detectPrefix($tables);

        if ('' === $this->detectedPrefix) {
            return false;
        }

        foreach (['flarum_sync_map', 'flarum_sync_state', 'flarum_sync_runs'] as $baseTable) {
            $target = $this->detectedPrefix.$baseTable;
            $variants = [];
            foreach ($tables as $table) {
                $table = (string) $table;
                $normalized = $this->normalizeTableName($table);
                if ($normalized === $target || $normalized === $baseTable) {
                    $variants[] = $table;
                }
            }

            if ([] === $variants) {
                return false;
            }

            if (1 === count($variants) && $target === $variants[0]) {
                continue;
            }

            $this->variants[$baseTable] = array_values(array_unique($variants));
        }

        return [] !== $this->variants;
    }

    protected function up(): void
    {
        $connection = $this->entityManager->getConnection();
        $quote = static fn (string $table): string => '`'.str_replace('`', '``', $table).'`';

        foreach ($this->variants as $baseTable => $variants) {
            $target = $this->detectedPrefix.$baseTable;
            $counts = [];
            foreach ($variants as $table) {
                $counts[$table] = (int) $connection->fetchOne('SELECT COUNT(*) FROM '.$quote($table));
            }

            $nonEmpty = array_keys(array_filter($counts, static fn (int $count): bool => $count > 0));
            if (count($nonEmpty) > 1) {
                throw new \RuntimeException(sprintf(
                    'Cannot repair duplicate Flarum sync tables for %s: more than one variant contains data.',
                    $baseTable
                ));
            }

            $primary = $nonEmpty[0] ?? (in_array($target, $variants, true) ? $target : $variants[0]);
            foreach ($variants as $table) {
                if ($table !== $primary) {
                    $this->addSql('DROP TABLE '.$quote($table));
                }
            }
            if ($primary !== $target) {
                $this->addSql('RENAME TABLE '.$quote($primary).' TO '.$quote($target));
            }
        }
    }

    /** @param list<string> $tables */
    private function detectPrefix(array $tables): string
    {
        foreach ($tables as $table) {
            $normalized = $this->normalizeTableName((string) $table);
            if (str_ends_with($normalized, '_plugins')) {
                return substr($normalized, 0, -strlen('plugins'));
            }
        }

        return '';
    }

    private function normalizeTableName(string $table): string
    {
        $separator = strrpos($table, '.');

        return false === $separator ? $table : substr($table, $separator + 1);
    }
}
