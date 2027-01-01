<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * 演示账号（普通考生）：登录后可直接看到一份完整的演示学习记录（作答历史、掌握度、错题本、待完成试卷）。
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('DEMO_EMAIL', 'demo@zhikao.local')],
            [
                'name' => '演示考生',
                'password' => env('DEMO_PASSWORD', 'zhikao123456'),
                'is_admin' => false,
                'email_verified_at' => now(),
            ],
        );
    }
}
