<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Api;

use DateTimeImmutable;
use DateTimeInterface;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumAuthException;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumNetworkException;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumPermissionException;
use MauticPlugin\MauticFlarumSyncBundle\Exception\FlarumSyncException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class FlarumClient implements FlarumClientInterface
{
    public const MAX_PAGE_SIZE = 50;

    /** @param array<string, mixed> $settings */
    public function __construct(private readonly HttpClientInterface $httpClient, private readonly array $settings = [])
    {
    }

    /** @param array<string, mixed> $settings */
    public function withSettings(array $settings): self
    {
        return new self($this->httpClient->withOptions($this->clientOptions($settings)), $settings);
    }

    public function testConnection(): void
    {
        $this->fetchUsers(0, 1);
    }

    public function fetchUsers(int $offset, int $limit): FlarumUserPage
    {
        if ($offset < 0 || $limit < 1) {
            throw new FlarumSyncException('Flarum pagination values must be positive.');
        }
        $limit = min($limit, self::MAX_PAGE_SIZE);

        $settings = $this->settings;
        $url      = rtrim((string) ($settings['base_url'] ?? ''), '/').'/api/users';
        if (!str_starts_with($url, 'https://') && !str_starts_with($url, 'http://')) {
            throw new FlarumSyncException('Flarum base URL must include http:// or https://.');
        }

        $query = [
            'page[limit]'  => $limit,
            'page[offset]' => $offset,
            // Both the 1.x users controller and 2.x user resource accept username.
            'sort'         => 'username',
        ];
        $headers = ['Accept' => 'application/vnd.api+json'];
        $token   = trim((string) ($settings['token'] ?? ''));
        if ('none' !== ($settings['auth_method'] ?? 'api_key') && '' !== $token) {
            $headers['Authorization'] = 'Token '.$token;
        }

        try {
            $response = $this->requestWithRetries($url, $query, $headers, $settings);
            $status   = $response->getStatusCode();
            if (401 === $status) {
                throw new FlarumAuthException('Flarum rejected the configured authentication token.');
            }
            if (403 === $status) {
                throw new FlarumPermissionException('Flarum denied access to the users endpoint. Check the API key permissions.');
            }
            if ($status < 200 || $status >= 300) {
                throw new FlarumNetworkException(sprintf('Flarum users endpoint returned HTTP %d.', $status));
            }

            $payload = $response->toArray(false);
        } catch (FlarumSyncException $exception) {
            throw $exception;
        } catch (TransportExceptionInterface $exception) {
            throw new FlarumNetworkException('Flarum network request failed.', 0, $exception);
        } catch (\Throwable $exception) {
            throw new FlarumNetworkException('Flarum response could not be read as JSON:API.', 0, $exception);
        }

        if (!isset($payload['data']) || !is_array($payload['data'])) {
            throw new FlarumSyncException('Flarum response did not contain a JSON:API data array.');
        }

        $users = [];
        foreach ($payload['data'] as $resource) {
            if (!is_array($resource) || !isset($resource['id'])) {
                throw new FlarumSyncException('Flarum returned a user resource without an id.');
            }
            $attributes = is_array($resource['attributes'] ?? null) ? $resource['attributes'] : [];
            $users[]    = new FlarumUser(
                (string) $resource['id'],
                $this->nullableString($attributes['email'] ?? null),
                $this->nullableString($attributes['displayName'] ?? null),
                $this->nullableString($attributes['username'] ?? null),
                $this->parseDate($attributes['lastSeenAt'] ?? null),
            );
        }

        $nextLink = $payload['links']['next'] ?? null;

        return new FlarumUserPage($users, is_string($nextLink) && '' !== $nextLink || count($users) === $limit);
    }

    /** @param array<string, mixed> $settings */
    private function clientOptions(array $settings): array
    {
        return [
            'timeout'     => max(1.0, min(300.0, (float) ($settings['timeout'] ?? 20))),
            'verify_peer' => (bool) ($settings['verify_tls'] ?? true),
            'verify_host' => (bool) ($settings['verify_tls'] ?? true),
        ];
    }

    /** @param array<string, mixed> $query @param array<string, string> $headers @param array<string, mixed> $settings */
    private function requestWithRetries(string $url, array $query, array $headers, array $settings): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $retries = max(0, min(10, (int) ($settings['retries'] ?? 3)));
        $last    = null;
        for ($attempt = 0; $attempt <= $retries; ++$attempt) {
            try {
                $response = $this->httpClient->request('GET', $url, [
                    'query'   => $query,
                    'headers' => $headers,
                ]);
                $status = $response->getStatusCode();
                if ($attempt < $retries && (429 === $status || $status >= 500)) {
                    $this->backoff($attempt, $response->getHeaders(false)['retry-after'][0] ?? null);
                    continue;
                }

                return $response;
            } catch (TransportExceptionInterface $exception) {
                $last = $exception;
                if ($attempt < $retries) {
                    $this->backoff($attempt, null);
                    continue;
                }
                throw $exception;
            }
        }

        throw $last ?? new FlarumNetworkException('Flarum request failed without a response.');
    }

    private function backoff(int $attempt, mixed $retryAfter): void
    {
        $seconds = is_numeric($retryAfter) ? (float) $retryAfter : 0.25 * (2 ** $attempt);
        usleep((int) (min(5.0, max(0.0, $seconds)) * 1_000_000));
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && '' !== trim((string) $value) ? (string) $value : null;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            throw new FlarumSyncException('Flarum returned an invalid lastSeenAt value.');
        }
    }
}
