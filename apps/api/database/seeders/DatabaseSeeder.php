<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DirectorySeeder::class,
            DemoUserSeeder::class,
            DemoExamSeeder::class,
            DemoActivitySeeder::class,
            CatalogExamSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
