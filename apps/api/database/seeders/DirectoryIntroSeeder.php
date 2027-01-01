<?php

namespace Database\Seeders;

use App\Models\DirectoryItem;
use Illuminate\Database\Seeder;

/**
 * 为全部 73 个职业资格目录条目写入「考试介绍」与「最近一场考试信息」。
 * 人工整理的重点考试数据见 data/directory_intros.php，其余条目按目录字段生成通用介绍与待公布安排。
 * 幂等，可重复执行：php artisan db:seed --class=DirectoryIntroSeeder --force
 */
class DirectoryIntroSeeder extends Seeder
{
    public function run(): void
    {
        $curated = require __DIR__.'/data/directory_intros.php';
        $updated = 0;

        foreach (DirectoryItem::query()->orderBy('sort')->orderBy('id')->get() as $item) {
            $key = $item->track.':'.$item->seq;
            $payload = $curated[$key] ?? $this->fallback($item);
            $item->update([
                'intro' => $payload['intro'],
                'schedule' => $payload['schedule'],
            ]);
            $updated++;
        }

        if ($this->command) {
            $this->command->info("DirectoryIntroSeeder: 已更新 {$updated} 个考试分类的介绍与最近考试信息。");
        }
    }

    private function fallback(DirectoryItem $item): array
    {
        $department = $item->department ?: '实施部门';
        $trackLabel = $item->track_label;
        $typeLabel = $item->type_label;
        $subitems = is_array($item->subitems) ? $item->subitems : [];

        $summary = "{$item->name}由{$department}组织实施，列入《国家职业资格目录（2021年版）》，属于{$trackLabel}（{$typeLabel}）。";
        if ($subitems !== []) {
            $summary .= '涵盖方向：'.implode('、', $subitems).'。';
        }
        if (! empty($item->note)) {
            $summary .= $item->note;
        }
        $summary .= '具体报考条件、考试科目、考试时间与证书用途以实施部门当年公告为准。';

        return [
            'intro' => [
                'tagline' => "{$item->name}——{$trackLabel} · {$typeLabel}",
                'summary' => $summary,
                'facts' => [
                    '实施部门' => $department,
                    '资格类别' => "{$trackLabel} · {$typeLabel}",
                    '考试安排' => '以实施部门当年公告为准，订阅后可第一时间收到报名提醒。',
                    '备考建议' => '先了解考试大纲与报考条件，结合官方教材与历年真题系统复习。',
                ],
                'tips' => [
                    "关注{$department}官方公告，及时完成报名、资格审核与缴费。",
                    '订阅后我们会在报名开始前通过邮箱提醒你，并推送该考试最新大纲与考试信息。',
                ],
            ],
            'schedule' => [
                'year' => 2027,
                'title' => "2027 年度{$item->name}考试安排",
                'registration' => null,
                'exam_date' => null,
                'exam_start' => null,
                'note' => "2027 年度报名与考试时间以{$department}官方公告为准；订阅后可第一时间收到提醒。",
                'source' => $department,
                'updated_at' => '2027-01-01',
            ],
        ];
    }
}
