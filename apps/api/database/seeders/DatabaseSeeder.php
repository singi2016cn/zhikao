<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DirectorySeeder::class,
            DirectoryIntroSeeder::class,
            DemoUserSeeder::class,
            DemoExamSeeder::class,
            DemoActivitySeeder::class,
            CatalogExamSeeder::class,
            JuniorAccounting2027Seeder::class,
            Accounting2027UpgradeSeeder::class,
            LegalExamUpgradeSeeder::class,
            CatalogSyllabusYearsSeeder::class,
            NonAccounting2026Seeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
