<?php

namespace App\Support;

use App\Models\DirectoryItem;
use App\Models\Exam;

/**
 * 把《国家职业资格目录》条目与已上线考试组装成前台可浏览的目录树。
 */
class Directory
{
    public const EDITION = '国家职业资格目录（2021年版）';

    public const EDITION_NOTE = '共 73 项：专业技术人员职业资格 60 项（准入类 33、水平评价类 27），技能人员职业资格 13 项；含 2026 年新纳入的养老服务师。';

    /** 热度排名前 N 的条目在目录中标记为「热门」 */
    public const HOT_LIMIT = 10;

    public static function payload(): array
    {
        $exams = Exam::query()
            ->whereNotNull('directory_item_id')
            ->orderBy('id')
            ->get();

        $byItem = [];
        foreach ($exams as $exam) {
            $byItem[$exam->directory_item_id][] = Presenter::examSummary($exam);
        }

        $items = DirectoryItem::query()->orderBy('sort')->orderBy('id')->get();

        $tracks = [];
        foreach ([DirectoryItem::TRACK_TECH, DirectoryItem::TRACK_SKILL] as $trackKey) {
            $trackItems = $items->where('track', $trackKey)->values();
            if ($trackItems->isEmpty()) {
                continue;
            }

            $types = [];
            foreach ([DirectoryItem::TYPE_ADMISSION, DirectoryItem::TYPE_EVALUATION] as $typeKey) {
                $typeItems = $trackItems->where('qualification_type', $typeKey)->values();
                if ($typeItems->isEmpty()) {
                    continue;
                }

                $types[] = [
                    'key' => $typeKey,
                    'name' => DirectoryItem::TYPES[$typeKey] ?? $typeKey,
                    'count' => $typeItems->count(),
                    'items' => $typeItems->map(function (DirectoryItem $item) use ($byItem) {
                        $linked = $byItem[$item->id] ?? [];

                        return [
                            'id' => $item->id,
                            'seq' => (int) $item->seq,
                            'name' => $item->name,
                            'department' => $item->department,
                            'type' => $item->qualification_type,
                            'type_label' => $item->type_label,
                            'track' => $item->track,
                            'track_label' => $item->track_label,
                            'subitems' => $item->subitems ?? [],
                            'note' => $item->note,
                            'intro' => $item->intro,
                            'schedule' => $item->schedule,
                            'popularity' => $item->popularity,
                            'is_hot' => $item->popularity !== null && $item->popularity <= self::HOT_LIMIT,
                            'exam' => $linked[0] ?? null,
                            'exams' => $linked,
                        ];
                    })->values()->all(),
                ];
            }

            $tracks[] = [
                'key' => $trackKey,
                'name' => DirectoryItem::TRACKS[$trackKey] ?? $trackKey,
                'count' => $trackItems->count(),
                'types' => $types,
            ];
        }

        return [
            'edition' => self::EDITION,
            'note' => self::EDITION_NOTE,
            'stats' => [
                'total' => $items->count(),
                'tech' => $items->where('track', DirectoryItem::TRACK_TECH)->count(),
                'skill' => $items->where('track', DirectoryItem::TRACK_SKILL)->count(),
                'admission' => $items->where('qualification_type', DirectoryItem::TYPE_ADMISSION)->count(),
                'evaluation' => $items->where('qualification_type', DirectoryItem::TYPE_EVALUATION)->count(),
                'online' => $items->filter(fn (DirectoryItem $i) => ! empty($byItem[$i->id]))->count(),
            ],
            'tracks' => $tracks,
        ];
    }
}
