<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Question extends Model
{
    protected $guarded = [];

    protected $casts = [
        'options' => 'array',
        'answer' => 'array',
        'difficulty' => 'integer',
        'year' => 'integer',
        'uses' => 'integer',
        'last_used_at' => 'datetime',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function knowledgePoints(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgePoint::class, 'question_knowledge_point', 'question_id', 'knowledge_point_id');
    }
}
