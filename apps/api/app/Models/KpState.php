<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpState extends Model
{
    protected $guarded = [];

    protected $casts = [
        'recent' => 'array',
        'srs' => 'array',
        'mastery' => 'float',
        'attempts' => 'integer',
        'correct' => 'integer',
        'correct_streak' => 'integer',
        'last_practiced_at' => 'datetime',
    ];

    public function knowledgePoint(): BelongsTo
    {
        return $this->belongsTo(KnowledgePoint::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
