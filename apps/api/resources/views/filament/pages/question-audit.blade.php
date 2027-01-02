<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
            <label style="display:flex;flex-direction:column;gap:4px;font-size:13px;min-width:220px;">
                <span>巡检范围</span>
                <select wire:model.live="examId" style="padding:6px 8px;border-radius:6px;border:1px solid #d1d5db;background:transparent;">
                    <option value="">全部考试</option>
                    @foreach ($this->exams as $id => $name)
                        <option value="{{ $id }}" @selected((int) $examId === (int) $id)>{{ $name }}（#{{ $id }}）</option>
                    @endforeach
                </select>
            </label>
            <x-filament::button wire:click="runAudit" icon="heroicon-o-arrow-path">
                重新巡检
            </x-filament::button>
            <x-filament::button wire:click="exportCsv" color="gray" icon="heroicon-o-arrow-down-tray">
                导出问题清单 CSV
            </x-filament::button>
        </div>
        <p style="margin-top:10px;font-size:12px;color:#6b7280;">
            只读扫描，不会修改题目数据。重复题干按「去除空白并转小写」后的题干判断；跨年份克隆题会被计入重复。
            @if (! empty($report['summary']['generated_at']))
                最近巡检：{{ $report['summary']['generated_at'] }}
            @endif
        </p>
    </x-filament::section>

    @if ($report)
        @php $s = $report['summary']; @endphp
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;">
            @foreach ([
                ['题目总数', $s['questions']],
                ['知识点总数', $s['knowledge_points']],
                ['平均每知识点题量', $s['avg_per_kp']],
                ['重复题干组数', $s['duplicate_groups']],
                ['涉及重复题目', $s['duplicate_questions']],
                ['缺解析', $s['missing_explanation']],
                ['未关联知识点', $s['missing_knowledge_point']],
                ['缺年份', $s['missing_year']],
                ['缺章节', $s['missing_chapter']],
                ['问题清单条数', $s['issues']],
            ] as [$label, $value])
                <div style="padding:12px 14px;border-radius:10px;border:1px solid #e5e7eb;">
                    <div style="font-size:12px;color:#6b7280;">{{ $label }}</div>
                    <div style="margin-top:4px;font-size:22px;font-weight:700;">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        <x-filament::section heading="按考试覆盖率（题量少的排在前面）">
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:13px;">
                    <thead>
                        <tr style="text-align:left;border-bottom:1px solid #e5e7eb;">
                            <th style="padding:6px 8px;">考试</th>
                            <th style="padding:6px 8px;">题数</th>
                            <th style="padding:6px 8px;">知识点</th>
                            <th style="padding:6px 8px;">题/知识点</th>
                            <th style="padding:6px 8px;">年份</th>
                            <th style="padding:6px 8px;">缺解析</th>
                            <th style="padding:6px 8px;">缺知识点</th>
                            <th style="padding:6px 8px;">缺年份</th>
                            <th style="padding:6px 8px;">重复题</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (array_slice($report['coverage'], 0, 60) as $row)
                            <tr style="border-bottom:1px solid #f3f4f6;">
                                <td style="padding:6px 8px;">{{ $row['exam_name'] }} <span style="color:#9ca3af;">#{{ $row['exam_id'] }}</span></td>
                                <td style="padding:6px 8px;">{{ $row['questions'] }}</td>
                                <td style="padding:6px 8px;">{{ $row['knowledge_points'] }}</td>
                                <td style="padding:6px 8px;font-weight:600;">{{ $row['avg_per_kp'] }}</td>
                                <td style="padding:6px 8px;">{{ $row['years'] ? implode(' / ', $row['years']) : '—' }}</td>
                                <td style="padding:6px 8px;">{{ $row['missing_explanation'] }}</td>
                                <td style="padding:6px 8px;">{{ $row['missing_knowledge_point'] }}</td>
                                <td style="padding:6px 8px;">{{ $row['missing_year'] }}</td>
                                <td style="padding:6px 8px;">{{ $row['duplicate_questions'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if (count($report['coverage']) > 60)
                    <p style="margin-top:8px;font-size:12px;color:#6b7280;">仅展示前 60 场考试，完整数据请导出 CSV 或使用命令 <code>php artisan questions:audit --json</code>。</p>
                @endif
            </div>
        </x-filament::section>

        <x-filament::section heading="重复题干 Top 20">
            @if (empty($report['duplicates']))
                <p style="font-size:13px;color:#6b7280;">未发现重复题干。</p>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:13px;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid #e5e7eb;">
                                <th style="padding:6px 8px;">重复题数</th>
                                <th style="padding:6px 8px;">跨考试</th>
                                <th style="padding:6px 8px;">考试 ID</th>
                                <th style="padding:6px 8px;">题目 ID</th>
                                <th style="padding:6px 8px;">题干预览</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_slice($report['duplicates'], 0, 20) as $group)
                                <tr style="border-bottom:1px solid #f3f4f6;">
                                    <td style="padding:6px 8px;font-weight:600;">{{ $group['count'] }}</td>
                                    <td style="padding:6px 8px;">{{ $group['cross_exam'] ? '是' : '否' }}</td>
                                    <td style="padding:6px 8px;">{{ implode(',', $group['exam_ids']) }}</td>
                                    <td style="padding:6px 8px;color:#6b7280;">{{ implode(',', array_slice($group['question_ids'], 0, 8)) }}{{ count($group['question_ids']) > 8 ? '…' : '' }}</td>
                                    <td style="padding:6px 8px;">{{ $group['stem'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
