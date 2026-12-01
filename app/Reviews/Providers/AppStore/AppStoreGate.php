<?php

namespace App\Reviews\Providers\AppStore;

use App\Reviews\Exceptions\ProviderUnavailable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use LogicException;

/**
 * Spaces every request to Apple at least `request_spacing_ms` apart, across all ingestions,
 * retries and lookups, in the web and worker processes alike. The slot schedule lives on a
 * shared cache store (the database), guarded by a short lock: each caller reserves the next
 * free slot under the lock, then sleeps until it outside the lock.
 */
class AppStoreGate
{
    private const LOCK = 'app_store:gate';

    private const NEXT_AT = 'app_store:gate:next_at';

    public const BUSY = 'The App Store is busy. Try again in a minute.';

    public function __construct(
        private readonly int $spacingMs,
        private readonly string $store,
    ) {}

    /**
     * Wait for this request's slot.
     *
     * @param  int|null  $maxWaitSeconds  null waits as long as it takes (queued jobs); a
     *                                    number gives up past it (web requests).
     *
     * @throws ProviderUnavailable when the slot is further away than $maxWaitSeconds.
     */
    public function wait(?int $maxWaitSeconds = null): void
    {
        if ($this->spacingMs <= 0) {
            return;
        }

        $cache = Cache::store($this->store);
        $locks = $cache->getStore();

        if (! $locks instanceof LockProvider) {
            throw new LogicException("The [{$this->store}] cache store can't hold the App Store gate lock.");
        }

        try {
            $waitMs = $locks->lock(self::LOCK, 10)->block(
                $maxWaitSeconds ?? 30,
                fn () => $this->reserve($cache, $maxWaitSeconds),
            );
        } catch (LockTimeoutException) {
            throw new ProviderUnavailable(self::BUSY);
        }

        if ($waitMs > 0) {
            Sleep::for($waitMs)->milliseconds();
        }
    }

    /**
     * Claims the next free slot and returns how long to wait for it, in milliseconds.
     */
    private function reserve(Repository $cache, ?int $maxWaitSeconds): int
    {
        $now = now()->getTimestampMs();
        $nextAt = (int) $cache->get(self::NEXT_AT, 0);
        $slot = max($now, $nextAt);
        $waitMs = $slot - $now;

        if ($maxWaitSeconds !== null && $waitMs > $maxWaitSeconds * 1000) {
            throw new ProviderUnavailable(self::BUSY);
        }

        // Kept a little past the slot so an idle gate expires on its own.
        $cache->put(self::NEXT_AT, $slot + $this->spacingMs, (int) ceil(($waitMs + $this->spacingMs) / 1000) + 60);

        return $waitMs;
    }
}
