<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Production seeding does nothing: create the platform owner with `php artisan platform:create-admin`. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Nothing to seed. Run `php artisan platform:create-admin` to create the platform owner.');
    }
}
