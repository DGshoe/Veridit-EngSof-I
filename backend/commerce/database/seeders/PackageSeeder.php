<?php

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Seeder;

/**
 * D2 catalog from config/commerce.php. Idempotent: safe to run on every deploy
 * (updates name/credits/price; existing orders keep their own snapshot).
 */
class PackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = config('commerce.packages');

        // Packages removed from the config (e.g. "teste" disabled) stop being sold;
        // the row stays so old orders keep their reference.
        Package::query()->whereNotIn('code', array_keys($packages))->update(['active' => false]);

        foreach ($packages as $code => $package) {
            Package::query()->updateOrCreate(['code' => $code], [
                'name' => $package['name'],
                'credits' => $package['credits'],
                'price_cents' => $package['price_cents'],
                'active' => true,
            ]);
        }
    }
}
