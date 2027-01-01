<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attempt extends Model
{
    protected $guarded = [];

    protected $casts = [
        'answers' => 'array',
        'progress' => 'array',
        'analysis' => 'array',
        'kp_effects' => 'array',
        'ai_analysis' => 'array',
        'score' => 'float',
        'total_score' => 'float',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'duration_sec' => 'integer',
    ];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
