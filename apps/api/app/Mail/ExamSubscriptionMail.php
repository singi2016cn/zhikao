<?php

namespace App\Mail;

use App\Models\ExamSubscription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 考试订阅邮件：订阅成功确认（welcome）与临近考试提醒（reminder）。
 */
class ExamSubscriptionMail extends Mailable
{
    public function __construct(
        public ExamSubscription $subscription,
        public string $kind = 'welcome',
        public ?string $examStart = null,
    ) {}

    public function envelope(): Envelope
    {
        $name = $this->examName();

        return new Envelope(
            subject: $this->kind === 'reminder'
                ? "考试提醒：{$name} 即将开考（{$this->examStart}）"
                : "订阅成功：{$name} 报名与考试提醒",
        );
    }

    public function content(): Content
    {
        $item = $this->subscription->directoryItem;

        return new Content(
            view: 'mail.exam-subscription',
            with: [
                'kind' => $this->kind,
                'email' => $this->subscription->email,
                'examName' => $this->examName(),
                'directoryName' => $item?->name ?? '考试',
                'schedule' => is_array($item?->schedule) ? $item->schedule : [],
                'examStart' => $this->examStart,
                'unsubscribeUrl' => $this->subscription->unsubscribeUrl(),
            ],
        );
    }

    public function examName(): string
    {
        $exam = $this->subscription->exam;
        if ($exam) {
            return $exam->name;
        }

        return $this->subscription->directoryItem?->name ?? '考试';
    }
}
