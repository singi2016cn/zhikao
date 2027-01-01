<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamInterest extends Model
{
    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'exam_id' => 'integer',
        'click_count' => 'integer',
        'last_clicked_at' => 'datetime',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
