<?php
return [
    'enabled'=>(bool)env('CATALOG_CACHE_ENABLED',false),
    'store'=>env('CATALOG_CACHE_STORE'),
    'ttl'=>max(5,min(120,(int)env('CATALOG_CACHE_TTL',60))),
];
