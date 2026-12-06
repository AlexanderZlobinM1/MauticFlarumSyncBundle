<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Api;

interface FlarumClientInterface
{
    public function testConnection(): void;

    public function fetchUsers(int $offset, int $limit): FlarumUserPage;
}
