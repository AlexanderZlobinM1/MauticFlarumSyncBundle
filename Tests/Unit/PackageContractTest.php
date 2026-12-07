<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PackageContractTest extends TestCase
{
    public function testPackageMetadataAndAlgorithmDeclareTheSecurityBoundary(): void
    {
        /** @var array<string, mixed> $composer */
        $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $algorithm = (string) file_get_contents(__DIR__.'/../../ALGORITHM.md');

        self::assertSame('GPL-3.0-or-later', $composer['license']);
        self::assertSame('mautic-plugin', $composer['type']);
        self::assertFileExists(__DIR__.'/../../DependencyInjection/MauticFlarumSyncExtension.php');
        self::assertStringContainsString('`GET /api/users`', $algorithm);
        self::assertStringContainsString('lastSeenAt', $algorithm);
        self::assertStringContainsString('не', $algorithm);
        self::assertStringContainsString('Пароли', $algorithm);
        self::assertStringNotContainsString('reverse sync', strtolower($algorithm));
    }
}
