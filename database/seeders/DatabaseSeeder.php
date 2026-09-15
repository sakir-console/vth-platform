<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Intentionally empty. VTH has no general seed data: accounts are created by
 * approved flows (Phase 1D), and browser-test accounts come from the guarded
 * testing-only command `vth:testing:auth-accounts`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        //
    }
}
