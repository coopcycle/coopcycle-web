<?php

namespace AppBundle\Geocoder;

use Redis;
use Spatie\GuzzleRateLimiterMiddleware\Store;

class RateLimiterStore implements Store
{
    /**
     * How long an untouched list is kept.
     *
     * The limiter only ever cares about the last time frame, so a provider that
     * stops being called has nothing worth keeping. Belt and braces: it means a
     * key cannot survive indefinitely even if trimming were ever skipped.
     */
    private const TTL = 60;

    /**
     * The most timestamps a single read will pull back.
     *
     * get() has no limit of its own -- the Store contract hands one to push()
     * and not to get() -- so the read is capped here instead. Trimming on write
     * is what normally keeps this list short, but that only helps if the process
     * doing the writing is the one that trims: an older release still pointed at
     * the same Redis, or a crash between the rPush and the lTrim, leaves a long
     * list behind that this read would otherwise pull back in full, every time.
     * Capping the read turns that from an unbounded cost into a bounded one.
     *
     * Set far above any sane per-second limit, so the caller still sees every
     * timestamp it would have acted on.
     */
    private const MAX_RETAINED = 1000;

    private $redis;
    private $service;

    public function __construct(Redis $redis, string $service)
    {
        $this->redis = $redis;
        $this->service = $service;
    }

    public function get(): array
    {
        return $this->redis->lRange($this->key(), -self::MAX_RETAINED, -1);
    }

    public function push(int $timestamp, int $limit)
    {
        $key = $this->key();

        // A limit of zero would make the trim below a no-op (LTRIM key 0 -1
        // keeps everything), which is the exact failure this method exists to
        // prevent -- so refuse to act on one.
        $keep = max(1, $limit);

        $this->redis->rPush($key, $timestamp);

        // The caller only looks at the newest $limit timestamps that fall inside
        // the current time frame, so anything older is dead weight -- and it is
        // not free weight: get() reads the list back on every request, so an
        // untrimmed list costs both Redis and this process more on each call
        // than the one before. Trimming here keeps that flat instead of linear.
        $this->redis->lTrim($key, -$keep, -1);
        $this->redis->expire($key, self::TTL);
    }

    private function key(): string
    {
        return sprintf('%s:rate-limiter', $this->service);
    }
}
