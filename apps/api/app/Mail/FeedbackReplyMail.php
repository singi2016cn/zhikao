<?php

namespace App\Mail;

use App\Models\Feedback;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 反馈处理结果回复邮件：管理员标记已修复并选择邮件回复时发送给提交者。
 */
class FeedbackReplyMail extends Mailable
{
    public function __construct(public Feedback $feedback) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "关于你反馈的问题（#{$this->feedback->id}）处理结果");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.feedback-reply',
            with: [
                'id' => $this->feedback->id,
                'type' => Feedback::TYPES[$this->feedback->type] ?? '反馈',
                'description' => $this->feedback->description,
                'adminNote' => trim((string) $this->feedback->admin_note),
                'webUrl' => rtrim((string) config('app.web_url', 'http://127.0.0.1:3000'), '/'),
            ],
        );
    }
}
