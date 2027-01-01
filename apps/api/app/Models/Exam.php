<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    protected $guarded = [];

    protected $casts = [
        'pass_ratio' => 'float',
        'blueprint' => 'array',
        'syllabus_editions' => 'array',
        'duration_min' => 'integer',
    ];

    public function directoryItem(): BelongsTo
    {
        return $this->belongsTo(DirectoryItem::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class)->orderBy('position')->orderBy('id');
    }

    public function knowledgePoints(): HasMany
    {
        return $this->hasMany(KnowledgePoint::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function papers(): HasMany
    {
        return $this->hasMany(Paper::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    public function mistakes(): HasMany
    {
        return $this->hasMany(Mistake::class);
    }

    public function kpStates(): HasMany
    {
        return $this->hasMany(KpState::class);
    }
}
