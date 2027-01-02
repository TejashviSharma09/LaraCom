<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class ProductionReady extends Command
{
    protected $signature = 'laracom:ready';

    protected $description = 'Check database schema and configured Redis without returning secrets';

    public function handle(): int
    {
        try {
            DB::table('migrations')->count();
            if (config('queue.default') === 'redis' || config('cache.default') === 'redis_coordination') {
                Redis::connection('default')->ping();
            }
            if (config('catalog_cache.enabled') || config('cache.default') === 'redis') {
                Redis::connection('cache')->ping();
            }
            $this->info('ready');

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('not ready');

            return self::FAILURE;
        }
    }
}
