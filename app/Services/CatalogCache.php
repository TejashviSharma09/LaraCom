<?php
namespace App\Services;
use App\Domain\CatalogInvalidation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;
final class CatalogCache {
    public function remember(string $kind,array $dimensions,callable $read): mixed {
        if (!config('catalog_cache.enabled')) { return $read(); }
        $lock=null;
        $acquired=false;
        try {
            $cache=Cache::store(config('catalog_cache.store') ?: config('cache.default'));
            $cache->add(CatalogInvalidation::KEY,(string)Str::uuid(),86400);
            $version=$cache->get(CatalogInvalidation::KEY);
            if (is_string($version)) {
                $key='laracom:catalog:v1:'.$version.':'.$kind.':'.hash('sha256',json_encode($dimensions,JSON_THROW_ON_ERROR));
                $cached=$cache->get($key);
                if ($cached!==null) { return $cached; }
                $lock=$cache->lock($key.':lock',5);
                $acquired=$lock->get();
            }
        } catch(Throwable $e) {
            logger()->warning('Catalog cache unavailable',['type'=>$e::class]);
        }
        // A contended/unavailable cache is not a reason to retry failing DB reads.
        if (!$acquired) { return $read(); }
        try {
            $value=$read(); // database failures must propagate; don't disguise as cache failures
            try { $cache->put($key,$value,(int)config('catalog_cache.ttl')); }
            catch(Throwable $e) { logger()->warning('Catalog cache write failed',['type'=>$e::class]); }
            return $value;
        } finally {
            try { $lock->release(); } catch(Throwable $e) { logger()->warning('Catalog lock release failed',['type'=>$e::class]); }
        }
    }
    public function page(string $kind,array $dimensions,int $page,int $size,callable $read): LengthAwarePaginator {
        // Cache data only; construct request-specific path/query URLs fresh.
        $data=$this->remember($kind,[...$dimensions,'page'=>$page,'size'=>$size,'currency'=>'USD'],function() use($read) {
            $paginator=$read();
            return ['items'=>$paginator->items(),'total'=>$paginator->total()];
        });
        return (new LengthAwarePaginator($data['items'],$data['total'],$size,$page,['path'=>request()->url()]))->withQueryString();
    }
}
