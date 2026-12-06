<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Api;

use DateTimeImmutable;

final class FlarumUser
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $email,
        public readonly ?string $displayName,
        public readonly ?string $username,
        public readonly ?DateTimeImmutable $lastSeenAt,
    ) {
    }

    /** @return array{email: ?string, displayName: ?string, username: ?string, lastSeenAt: ?string} */
    public function toScalarArray(): array
    {
        return [
            'email'       => $this->email,
            'displayName' => $this->displayName,
            'username'    => $this->username,
            'lastSeenAt'  => $this->lastSeenAt?->format(DATE_ATOM),
        ];
    }
}
