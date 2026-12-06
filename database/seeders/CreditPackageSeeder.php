<?php

namespace Database\Seeders;

use App\Domain\Billing\Models\CreditPackage;
use Illuminate\Database\Seeder;

/**
 * Initial portfolio pricing (HLD A8), not validated commercial pricing.
 * Runs only while there is no package at all, so admin edits are never undone.
 */
class CreditPackageSeeder extends Seeder
{
    public function run(): void
    {
        if (CreditPackage::withTrashed()->exists()) {
            return;
        }

        $packages = [
            ['Starter', 50, 499, false],
            ['Standard', 150, 999, true],
            ['Business', 400, 1999, false],
        ];

        foreach ($packages as $position => [$name, $credits, $cents, $highlighted]) {
            CreditPackage::query()->create([
                'name' => $name,
                'credits' => $credits,
                'price_cents' => $cents,
                'is_highlighted' => $highlighted,
                'sort_order' => $position + 1,
            ]);
        }
    }
}
