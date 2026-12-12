<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Integration;

use MauticPlugin\MauticFlarumSyncBundle\Api\FlarumClient;

final class FlarumSyncSettings
{
    public const SOURCE_FIELDS = ['email', 'displayName', 'username', 'lastSeenAt'];

    public function __construct(
        public readonly string $baseUrl,
        public readonly string $authMethod,
        public readonly string $token,
        public readonly int $timeout,
        public readonly bool $verifyTls,
        public readonly int $retries,
        public readonly int $pageSize,
        public readonly int $batchSize,
        public readonly string $matchField,
        /** @var array<string, string> */
        public readonly array $mapping,
        /** @var list<int> */
        public readonly array $tagIds,
    ) {
    }

    /** @param array<string, mixed> $keys */
    public static function from(array $keys): self
    {
        $authMethod = (string) ($keys['auth_method'] ?? 'api_key');
        $matchField = (string) ($keys['match_field'] ?? 'email');
        $tagIds = self::tagIds($keys);
        $mapping = [];
        foreach (self::SOURCE_FIELDS as $field) {
            $mapping[$field] = trim((string) ($keys['map_'.$field] ?? ''));
        }

        return new self(
            trim((string) ($keys['base_url'] ?? '')),
            in_array($authMethod, ['api_key', 'access_token', 'none'], true) ? $authMethod : 'api_key',
            (string) ($keys['flarum_token'] ?? ''),
            self::boundedInt($keys['timeout'] ?? 20, 1, 300, 20),
            self::toBool($keys['verify_tls'] ?? true),
            self::boundedInt($keys['retries'] ?? 3, 0, 10, 3),
            self::boundedInt($keys['page_size'] ?? 50, 1, FlarumClient::MAX_PAGE_SIZE, 50),
            self::boundedInt($keys['batch_size'] ?? 50, 1, 500, 50),
            in_array($matchField, self::SOURCE_FIELDS, true) ? $matchField : 'email',
            $mapping,
            $tagIds,
        );
    }

    /** @return array<string, mixed> */
    public function toClientArray(): array
    {
        return [
            'base_url'    => $this->baseUrl,
            'auth_method' => $this->authMethod,
            'token'       => $this->token,
            'timeout'     => $this->timeout,
            'verify_tls'  => $this->verifyTls,
            'retries'     => $this->retries,
        ];
    }

    private static function boundedInt(mixed $value, int $min, int $max, int $default): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }

    private static function toBool(mixed $value): bool
    {
        return is_bool($value) ? $value : in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    /** @param array<string, mixed> $keys @return list<int> */
    private static function tagIds(array $keys): array
    {
        $rawIds = $keys['tag_ids'] ?? null;
        if (!is_array($rawIds)) {
            $rawIds = [];
        }

        $ids = [];
        foreach ($rawIds as $rawId) {
            if (is_numeric($rawId) && (int) $rawId > 0) {
                $ids[(int) $rawId] = (int) $rawId;
            }
        }

        return array_values($ids);
    }
}
