<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\ExamSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 账号闭环测试：忘记密码 / 重置密码 / 注销账号：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=AccountSecurityTest
 */
class AccountSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('password_reset_tokens')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试。');
        }
    }

    private function makeUser(string $email, string $password = 'old-pass-123'): User
    {
        return User::create([
            'name' => '测试用户',
            'email' => $email,
            'password' => $password,
            'is_admin' => false,
        ]);
    }

    public function test_forgot_password_sends_reset_mail_only_for_existing_user(): void
    {
        Mail::fake();

        $email = 'reset-mail-'.uniqid().'@example.com';
        $user = $this->makeUser($email);

        $this->postJson('/api/auth/forgot-password', ['email' => '  '.strtoupper($email).'  '])
            ->assertOk()
            ->assertJson(['ok' => true]);

        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($email) {
            return $mail->hasTo($email) && $mail->token !== '';
        });

        $mail = new PasswordResetMail($user, 'sample-token');
        $html = $mail->render();
        $this->assertStringContainsString('/reset-password?token=sample-token', $html);
        $this->assertStringContainsString(rawurlencode($email), $html);

        // 不存在的邮箱也返回同样的成功提示，且不发送邮件（避免枚举账号）
        $this->postJson('/api/auth/forgot-password', ['email' => 'not-registered@example.com'])
            ->assertOk()
            ->assertJson(['ok' => true]);
        Mail::assertSent(PasswordResetMail::class, 1);

        $this->postJson('/api/auth/forgot-password', ['email' => 'bad-email'])->assertStatus(422);
    }

    public function test_reset_password_updates_password_and_revokes_tokens(): void
    {
        Mail::fake();

        $email = 'reset-pass-'.uniqid().'@example.com';
        $user = $this->makeUser($email, 'old-pass-123');
        $oldToken = $user->createToken('web')->plainTextToken;
        $this->assertSame(1, $user->tokens()->count());

        $resetToken = Password::broker()->createToken($user);

        // 错误令牌被拒绝
        $this->postJson('/api/auth/reset-password', [
            'token' => 'wrong-token',
            'email' => $email,
            'password' => 'new-pass-456',
            'password_confirmation' => 'new-pass-456',
        ])->assertStatus(422);

        $this->postJson('/api/auth/reset-password', [
            'token' => $resetToken,
            'email' => $email,
            'password' => 'new-pass-456',
            'password_confirmation' => 'new-pass-456',
        ])->assertOk()->assertJson(['ok' => true]);

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('new-pass-456', $fresh->password));
        $this->assertFalse(Hash::check('old-pass-123', $fresh->password));
        $this->assertSame(0, $fresh->tokens()->count());

        // 旧 token 失效，新密码可登录
        $this->withHeader('Authorization', 'Bearer '.$oldToken)->getJson('/api/auth/me')->assertOk()->assertJson(['user' => null]);
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'new-pass-456'])->assertOk();
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'old-pass-123'])->assertStatus(422);

        // 令牌只能使用一次
        $this->postJson('/api/auth/reset-password', [
            'token' => $resetToken,
            'email' => $email,
            'password' => 'another-789',
            'password_confirmation' => 'another-789',
        ])->assertStatus(422);
    }

    public function test_delete_account_requires_password_and_cleans_data(): void
    {
        $email = 'delete-me-'.uniqid().'@example.com';
        $user = $this->makeUser($email, 'delete-pass-123');
        $token = $user->createToken('web')->plainTextToken;

        ExamSubscription::create([
            'directory_item_id' => 1,
            'email' => $email,
            'status' => 'active',
            'source' => 'landing',
        ]);

        // 未登录
        $this->deleteJson('/api/account', ['password' => 'delete-pass-123'])->assertStatus(401);

        // 密码错误
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/account', ['password' => 'wrong-password'])
            ->assertStatus(422);
        $this->assertNotNull(User::find($user->id));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/account', ['password' => 'delete-pass-123'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertNull(User::find($user->id));
        $this->assertSame(0, ExamSubscription::where('email', $email)->count());
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/auth/me')->assertOk()->assertJson(['user' => null]);
    }
}
