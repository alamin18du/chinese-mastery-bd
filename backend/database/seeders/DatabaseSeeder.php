<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Safe to run again: each seeder leaves existing records alone. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AccessSeeder::class, SettingsSeeder::class, PlanSeeder::class, HskContentSeeder::class, QuestionBankSeeder::class, SitePagesSeeder::class]);
    }
}
