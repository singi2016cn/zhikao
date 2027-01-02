<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Feedback extends Model
{
    protected $table = 'feedbacks';

    protected $guarded = [];

    protected $casts = [
        'context' => 'array',
        'images' => 'array',
        'resolved_at' => 'datetime',
        'replied_at' => 'datetime',
    ];

    public const TYPES = [
        'suggestion' => '功能建议',
        'bug' => 'Bug 反馈',
    ];

    public const STATUSES = [
        'open' => '待处理',
        'processing' => '处理中',
        'resolved' => '已修复',
        'closed' => '已关闭',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Feedback $feedback) {
            $paths = is_array($feedback->images) ? $feedback->images : [];
            if ($paths !== []) {
                Storage::disk('public')->delete($paths);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return in_array($this->status, ['open', 'processing'], true);
    }

    /**
     * 提交者留的联系方式若是邮箱，可用于回复处理结果。
     */
    public function replyEmail(): ?string
    {
        $contact = trim((string) $this->contact);
        if ($contact === '' || filter_var($contact, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $contact;
    }
}
