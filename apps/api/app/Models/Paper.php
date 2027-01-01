<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Paper extends Model
{
    protected $guarded = [];

    protected $casts = [
        'question_ids' => 'array',
        'score_rule' => 'array',
        'meta' => 'array',
        'total_score' => 'float',
        'pass_score' => 'float',
        'duration_min' => 'integer',
        'year' => 'integer',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(Attempt::class)->latestOfMany();
    }
}
