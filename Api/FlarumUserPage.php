<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Api;

final class FlarumUserPage
{
    /** @param list<FlarumUser> $users */
    public function __construct(
        public readonly array $users,
        public readonly bool $hasMore,
    ) {
    }
}
