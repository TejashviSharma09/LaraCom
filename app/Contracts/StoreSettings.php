<?php
namespace App\Contracts;
interface StoreSettings {
    public function get(string $key): mixed;
    public function getMany(bool $publicOnly=false): array;
    public function set(string $key,mixed $value,int $version,int $actorId): array;
}
