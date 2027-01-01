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
    ];

    public const STATUSES = [
        'active' => '订阅中',
        'unsubscribed' => '已退订',
    ];

    public function directoryItem(): BelongsTo
    {
        return $this->belongsTo(DirectoryItem::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
