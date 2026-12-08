<?php

namespace App\Domain\Catalog\Observers;

use App\Domain\Catalog\LandingCatalog;
use Illuminate\Database\Eloquent\Model;

/** Rebuilds the landing page data after any change to a template, category or package. */
class ClearLandingCache
{
    public function __construct(private LandingCatalog $landing) {}

    public function saved(Model $model): void
    {
        $this->landing->forget();
    }

    public function deleted(Model $model): void
    {
        $this->landing->forget();
    }

    public function restored(Model $model): void
    {
        $this->landing->forget();
    }
}
