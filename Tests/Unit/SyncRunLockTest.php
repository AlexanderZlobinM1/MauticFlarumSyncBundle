<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Tests\Unit;

use MauticPlugin\MauticFlarumSyncBundle\Sync\SyncRunLock;
use PHPUnit\Framework\TestCase;

final class SyncRunLockTest extends TestCase
{
    public function testOnlyOneRunCanHoldTheWorkspaceLock(): void
    {
        $first = new SyncRunLock();
        $second = new SyncRunLock();

        self::assertTrue($first->acquire());
        self::assertFalse($second->acquire());

        $first->release();
        self::assertTrue($second->acquire());
        $second->release();
    }
}
