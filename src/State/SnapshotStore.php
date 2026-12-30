<?php

namespace Doppar\Ripple\State;

use Doppar\Ripple\Support\Config;
use Phaseolies\Cache\CacheStore;
use Psr\SimpleCache\CacheInterface;
use Symfony\Component\Cache\PruneableInterface;

final class SnapshotStore
{
    /**
     * The cache key prefix of every snapshot.
     *
     * @var string
     */
    private const PREFIX = 'ripple.snapshot.';

    /**
     * Get the markup the browser shows for the given version, or null when it is not stored.
     *
     * @param string $version
     * @return ?string
     */
    public function get(string $version): ?string
    {
        $html = $this->attempt($version, static fn (CacheInterface $cache, string $key) => $cache->get($key));

        return is_string($html) ? $html : null;
    }

    /**
     * Store the markup the browser shows after an update.
     *
     * @param string $version
     * @param string $html
     * @return void
     */
    public function put(string $version, string $html): void
    {
        $ttl = max(1, (int) Config::get('ripple.performance.snapshot_ttl', 3600));

        $this->attempt($version, static fn (CacheInterface $cache, string $key) => $cache->set($key, $html, $ttl));
    }

    /**
     * Remove a snapshot the browser no longer shows.
     *
     * @param string $version
     * @return void
     */
    public function forget(string $version): void
    {
        $this->attempt($version, static fn (CacheInterface $cache, string $key) => $cache->delete($key));
    }

    /**
     * Remove expired entries from a cache that does not do so by itself.
     *
     * @return bool
     */
    public function prune(): bool
    {
        $adapter = $this->cache()?->getAdapter();

        return $adapter instanceof PruneableInterface && $adapter->prune();
    }

    /**
     * Run a cache operation, treating an unavailable cache as an empty one.
     *
     * @param string $version
     * @param callable(CacheInterface, string): mixed $operation
     * @return mixed
     */
    private function attempt(string $version, callable $operation): mixed
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $version) !== 1 || ! $this->isEnabled()) {
            return null;
        }

        try {
            $cache = $this->cache();

            return $cache === null ? null : $operation($cache, self::PREFIX . $version);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Determine whether snapshots are turned on.
     *
     * @return bool
     */
    private function isEnabled(): bool
    {
        return filter_var(Config::get('ripple.performance.snapshots', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Get the application cache, or null when there is none.
     *
     * @return ?CacheStore
     */
    private function cache(): ?CacheStore
    {
        try {
            $cache = cache();
        } catch (\Throwable) {
            return null;
        }

        return $cache instanceof CacheStore ? $cache : null;
    }
}
