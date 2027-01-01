<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@zhikao.local')],
            [
                'name' => '管理员',
                'password' => env('ADMIN_PASSWORD', 'zhikao123456'),
                'is_admin' => true,
                'email_verified_at' => now(),
            ],
        );
    }
}
