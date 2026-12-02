<?php

declare(strict_types=1);

namespace WordPress\Agy\Cache;

/**
 * Built-in Edge-Aware Surrogate-Key Page Cache Engine (Upgrade 5).
 *
 * Supports tag-based invalidation (post:123, term:45, menu:main) and generates
 * standard Cache-Tag / Surrogate-Key headers for Cloudflare, Fastly, Varnish, and Nginx.
 */
final class SurrogateCacheEngine
{
    /** @var array<string, array{body: string, tags: list<string>, expires_at: int, headers: array<string, string>}> */
    private array $store = [];

    /** @var array<string, list<string>> tag => list of cache keys */
    private array $tagIndex = [];

    /** @var list<string> */
    private array $purgedTagsLog = [];

    public function __construct(
        private readonly ?string $diskDir = null,
    ) {
    }

    /**
     * Store a rendered response with surrogate tags and TTL.
     *
     * @param list<string>          $tags
     * @param array<string, string> $extraHeaders
     */
    public function put(string $key, string $body, array $tags, int $ttlSeconds = 3600, array $extraHeaders = []): void
    {
        $cleanTags = array_values(array_unique(array_filter(array_map('trim', $tags))));
        $expiresAt = time() + max(1, $ttlSeconds);

        $headers = array_merge($extraHeaders, $this->buildEdgeHeaders($cleanTags, $ttlSeconds));

        $entry = [
            'body'       => $body,
            'tags'       => $cleanTags,
            'expires_at' => $expiresAt,
            'headers'    => $headers,
        ];

        $this->store[$key] = $entry;
        foreach ($cleanTags as $tag) {
            $this->tagIndex[$tag][] = $key;
            $this->tagIndex[$tag]   = array_values(array_unique($this->tagIndex[$tag]));
        }

        if ($this->diskDir !== null) {
            if (!is_dir($this->diskDir)) {
                @mkdir($this->diskDir, 0755, true);
            }
            @file_put_contents($this->diskPath($key), json_encode($entry, JSON_THROW_ON_ERROR));
        }
    }

    /**
     * Retrieve a cached entry if present and not expired.
     *
     * @return ?array{body: string, tags: list<string>, expires_at: int, headers: array<string, string>}
     */
    public function get(string $key): ?array
    {
        $entry = $this->store[$key] ?? null;

        if ($entry === null && $this->diskDir !== null) {
            $path = $this->diskPath($key);
            if (is_file($path)) {
                $raw = file_get_contents($path);
                if ($raw !== false) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $entry = $decoded;
                    }
                }
            }
        }

        if ($entry === null) {
            return null;
        }

        if ((int) $entry['expires_at'] < time()) {
            $this->delete($key);
            return null;
        }

        return $entry;
    }

    /**
     * Purge all cached entries associated with any of the given surrogate tags.
     *
     * @param list<string> $tags
     * @return int Number of invalidated cache entries.
     */
    public function purgeByTags(array $tags): int
    {
        $invalidatedKeys = [];

        foreach ($tags as $tag) {
            $this->purgedTagsLog[] = $tag;
            foreach ($this->tagIndex[$tag] ?? [] as $key) {
                $invalidatedKeys[$key] = true;
            }
            unset($this->tagIndex[$tag]);
        }

        foreach (array_keys($invalidatedKeys) as $key) {
            $this->delete($key);
        }

        return count($invalidatedKeys);
    }

    public function delete(string $key): void
    {
        unset($this->store[$key]);
        if ($this->diskDir !== null) {
            $path = $this->diskPath($key);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Build standard edge CDN invalidation & caching headers.
     *
     * @param list<string> $tags
     * @return array<string, string>
     */
    public function buildEdgeHeaders(array $tags, int $ttlSeconds): array
    {
        $headers = [
            'Cache-Control' => sprintf('public, max-age=%d, stale-while-revalidate=60', max(1, $ttlSeconds)),
            'X-Agy-Cache'   => 'HIT',
        ];

        if ($tags !== []) {
            $headers['Cache-Tag']     = implode(',', $tags);
            $headers['Surrogate-Key'] = implode(' ', $tags);
        }

        return $headers;
    }

    /**
     * @return list<string>
     */
    public function getPurgedTagsLog(): array
    {
        return $this->purgedTagsLog;
    }

    private function diskPath(string $key): string
    {
        return rtrim((string) $this->diskDir, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
