<?php

use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('seeding creates the starting catalog and no account outside local', function () {
    $this->seed(DatabaseSeeder::class);

    expect(CreditPackage::query()->orderBy('sort_order')->get()->map->only('name', 'credits', 'price_cents')->all())->toBe([
        ['name' => 'Starter', 'credits' => 50, 'price_cents' => 499],
        ['name' => 'Standard', 'credits' => 150, 'price_cents' => 999],
        ['name' => 'Business', 'credits' => 400, 'price_cents' => 1999],
    ])
        ->and(TemplateCategory::query()->count())->toBe(6)
        ->and(Template::query()->count())->toBe(19)
        ->and(Template::query()->distinct()->count('sort_order'))->toBe(19)
        ->and(SystemTone::query()->count())->toBe(5)
        ->and(User::query()->count())->toBe(0);
});

test('seeding again keeps admin changes and adds nothing back', function () {
    $this->seed(DatabaseSeeder::class);

    Template::query()->where('slug', 'facebook-post')->firstOrFail()->update(['name' => 'Renamed']);
    CreditPackage::query()->where('name', 'Starter')->firstOrFail()->delete();
    SystemTone::query()->where('name', 'Witty')->delete();

    $this->seed(DatabaseSeeder::class);

    expect(Template::query()->count())->toBe(19)
        ->and(Template::query()->where('name', 'Facebook Post')->exists())->toBeFalse()
        ->and(CreditPackage::query()->count())->toBe(2)
        ->and(SystemTone::query()->count())->toBe(4);
});
