<?php

namespace App\Domain;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CatalogInvalidation
{
    // Version marker for opt-in cache-aside public reads.
    public const KEY = 'laracom:catalog:revision';

    public function afterCommit(): void
    {
        $invalidate = static function (): void {
            try {
                Cache::store(config('catalog_cache.store') ?: config('cache.default'))->forget(self::KEY);
            } catch (Throwable $exception) {
                // Noncritical cache signal; never report a committed mutation as rolled back.
                Log::warning('Catalog cache invalidation failed', ['type' => $exception::class]);
            }
        };
        if (DB::transactionLevel() > 0) { DB::afterCommit($invalidate); }
        else { $invalidate(); }
    }
}
