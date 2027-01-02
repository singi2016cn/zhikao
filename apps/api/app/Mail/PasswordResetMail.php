<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 找回密码邮件：发送重置链接到前台 /reset-password 页面。
 */
class PasswordResetMail extends Mailable
{
    public function __construct(
        public User $user,
        public string $token,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '重置知考账号密码');
    }

    public function content(): Content
    {
        $base = rtrim((string) config('app.web_url', 'http://127.0.0.1:3000'), '/');
        $broker = (string) config('auth.defaults.passwords', 'users');
        $expire = (int) config("auth.passwords.{$broker}.expire", 60);

        return new Content(
            view: 'mail.password-reset',
            with: [
                'name' => $this->user->name,
                'email' => $this->user->email,
                'resetUrl' => $base.'/reset-password?'.http_build_query([
                    'token' => $this->token,
                    'email' => $this->user->email,
                ]),
                'expireMinutes' => $expire,
            ],
        );
    }
}
