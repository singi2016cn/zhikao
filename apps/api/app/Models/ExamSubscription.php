<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 考试报名提醒 / 最新信息邮箱订阅（按考试分类，可选具体考试方向）。
 */
class ExamSubscription extends Model
{
    protected $guarded = [];

    protected $casts = [
        'directory_item_id' => 'integer',
        'exam_id' => 'integer',
        'notified_events' => 'array',
        'last_notified_at' => 'datetime',
    ];

    public const STATUSES = [
        'active' => '订阅中',
        'unsubscribed' => '已退订',
    ];

    protected static function booted(): void
    {
        static::creating(function (ExamSubscription $subscription) {
            if (empty($subscription->unsubscribe_token)) {
                $subscription->unsubscribe_token = self::generateToken();
            }
        });
    }

    public static function generateToken(): string
    {
        return bin2hex(random_bytes(24));
    }

    /**
     * 前台退订页链接（邮件正文中使用）。
     */
    public function unsubscribeUrl(): string
    {
        $base = rtrim((string) config('app.web_url', 'http://127.0.0.1:3000'), '/');

        return $base.'/unsubscribe?token='.($this->unsubscribe_token ?? '');
    }

    public function directoryItem(): BelongsTo
    {
        return $this->belongsTo(DirectoryItem::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
