<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 国家职业资格目录条目（《国家职业资格目录（2021年版）》，含 2026 年新纳入的养老服务师）。
 */
class DirectoryItem extends Model
{
    public const TRACK_TECH = 'tech';

    public const TRACK_SKILL = 'skill';

    public const TRACKS = [
        self::TRACK_TECH => '专业技术人员职业资格',
        self::TRACK_SKILL => '技能人员职业资格',
    ];

    public const TYPE_ADMISSION = 'admission';

    public const TYPE_EVALUATION = 'evaluation';

    public const TYPES = [
        self::TYPE_ADMISSION => '准入类',
        self::TYPE_EVALUATION => '水平评价类',
    ];

    protected $guarded = [];

    protected $casts = [
        'subitems' => 'array',
        'intro' => 'array',
        'schedule' => 'array',
        'seq' => 'integer',
        'sort' => 'integer',
        'popularity' => 'integer',
    ];

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function getTrackLabelAttribute(): string
    {
        return self::TRACKS[$this->track] ?? (string) $this->track;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->qualification_type] ?? (string) $this->qualification_type;
    }
}
