<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mistake extends Model
{
    protected $guarded = [];

    protected $casts = [
        'history' => 'array',
        'last_wrong_at' => 'datetime',
        'resolved_at' => 'datetime',
        'wrong_count' => 'integer',
        'resolve_streak' => 'integer',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
