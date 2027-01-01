<?php

namespace App\Observers;

use App\Domain\CatalogInvalidation;
use Illuminate\Database\Eloquent\Model;

final class CatalogObserver
{
    public function saved(Model $model): void
    {
        app(CatalogInvalidation::class)->afterCommit();
    }

    public function deleted(Model $model): void
    {
        app(CatalogInvalidation::class)->afterCommit();
    }
}
