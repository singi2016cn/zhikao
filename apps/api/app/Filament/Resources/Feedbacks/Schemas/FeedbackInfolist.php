<?php

namespace App\Filament\Resources\Feedbacks\Schemas;

use App\Filament\Resources\Feedbacks\FeedbackActions;
use App\Models\Feedback;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

class FeedbackInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('反馈内容')
                    ->schema([
                        TextEntry::make('id')->label('编号'),
                        TextEntry::make('type')
                            ->label('类型')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Feedback::TYPES[$state] ?? $state)
                            ->color(fn ($state) => $state === 'bug' ? 'danger' : 'info'),
                        TextEntry::make('status')
                            ->label('状态')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Feedback::STATUSES[$state] ?? $state)
                            ->color(fn ($state) => match ($state) {
                                'open' => 'danger',
                                'processing' => 'warning',
                                'resolved' => 'success',
                                default => 'gray',
                            }),
                        TextEntry::make('submitter')
                            ->label('提交人')
                            ->state(function (Feedback $record): string {
                                if ($record->user) {
                                    return "{$record->user->name}（{$record->user->email}）";
                                }

                                return $record->guest_id ? '浏览器游客 · '.$record->guest_id : '匿名请求';
                            })
                            ->columnSpanFull(),
                        TextEntry::make('contact')->label('联系方式')->placeholder('未填写')->copyable(),
                        TextEntry::make('created_at')->label('提交时间')->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('resolved_at')->label('修复时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                        TextEntry::make('replied_at')->label('邮件回复时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                        TextEntry::make('description')
                            ->label('问题 / 建议描述')
                            ->placeholder('—')
                            ->columnSpanFull(),
                        TextEntry::make('admin_note')
                            ->label('处理 / 修复说明')
                            ->placeholder('尚未填写处理说明')
                            ->columnSpanFull(),
                    ])
                    ->columns(4)
                    ->columnSpanFull(),

                Section::make('现场截图')
                    ->description('第 1 张通常为提交前自动截取的页面快照，其余为用户手动上传的错误截图；点击图片可在新窗口查看原图。')
                    ->schema([
                        TextEntry::make('images_gallery')
                            ->hiddenLabel()
                            ->html()
                            ->state(fn (Feedback $record): string => self::renderImages($record))
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                Section::make('现场上下文（用于问题还原）')
                    ->schema([
                        TextEntry::make('context_url')
                            ->label('原页面 URL')
                            ->state(fn (Feedback $record) => $record->context['url'] ?? '—')
                            ->url(fn (Feedback $record) => FeedbackActions::safeOriginalUrl($record))
                            ->openUrlInNewTab()
                            ->copyable()
                            ->columnSpanFull(),
                        TextEntry::make('context_path')
                            ->label('页面路径')
                            ->state(fn (Feedback $record) => $record->context['path'] ?? '—')
                            ->copyable(),
                        TextEntry::make('context_title')->label('页面标题')->state(fn (Feedback $record) => $record->context['title'] ?? '—'),
                        TextEntry::make('context_exam')
                            ->label('当前考试')
                            ->state(fn (Feedback $record) => ($record->context['exam_name'] ?? null) ?: (($record->context['exam_id'] ?? null) ? '考试 #'.$record->context['exam_id'] : '—')),
                        TextEntry::make('context_theme')
                            ->label('主题')
                            ->state(fn (Feedback $record) => match ($record->context['theme'] ?? '') {
                                'dark' => '深色（墨色夜读）',
                                'light' => '浅色（宣纸日读）',
                                default => '—',
                            }),
                        TextEntry::make('context_screen')
                            ->label('屏幕 / 视口')
                            ->state(fn (Feedback $record) => trim(($record->context['screen'] ?? '').' / '.($record->context['viewport'] ?? ''), ' /') ?: '—'),
                        TextEntry::make('context_ua')
                            ->label('浏览器 UA')
                            ->state(fn (Feedback $record) => $record->context['user_agent'] ?? '—')
                            ->copyable()
                            ->columnSpan(2),
                        TextEntry::make('context_timezone')
                            ->label('时区 / 客户端时间')
                            ->state(fn (Feedback $record) => trim(($record->context['timezone'] ?? '').' '.($record->context['client_time'] ?? '')) ?: '—'),
                        TextEntry::make('context_server_time')
                            ->label('服务端接收时间')
                            ->state(fn (Feedback $record) => $record->context['server_time'] ?? '—'),
                        TextEntry::make('context_errors')
                            ->label('最近前端运行报错')
                            ->html()
                            ->state(fn (Feedback $record): string => self::renderErrors($record))
                            ->columnSpanFull(),
                    ])
                    ->columns(4)
                    ->collapsible()
                    ->columnSpanFull(),
            ]);
    }

    private static function renderImages(Feedback $record): string
    {
        $paths = array_values(array_filter(is_array($record->images) ? $record->images : []));
        if ($paths === []) {
            return '<span style="color:#8b8171">该反馈没有附带截图</span>';
        }

        $html = '<div style="display:flex;flex-wrap:wrap;gap:14px">';
        foreach ($paths as $i => $path) {
            if (! is_string($path) || ! preg_match('#^feedbacks/[\w./-]+$#', $path) || str_contains($path, '..')) {
                continue;
            }
            $url = e(Storage::disk('public')->url($path));
            $tag = $i === 0 ? '自动截图' : '截图 #'.($i + 1);
            $html .= '<div style="display:flex;flex-direction:column;gap:6px;align-items:center">'
                .'<a href="'.$url.'" target="_blank" rel="noopener" style="display:block;border:1px solid rgba(128,128,128,.25);border-radius:10px;overflow:hidden;background:#fff">'
                .'<img src="'.$url.'" alt="'.$tag.'" style="max-width:280px;max-height:180px;display:block;object-fit:contain" />'
                .'</a>'
                .'<small style="opacity:.75">'.e($tag).'</small>'
                .'</div>';
        }
        $html .= '</div>';

        return $html;
    }

    private static function renderErrors(Feedback $record): string
    {
        $errors = $record->context['recent_errors'] ?? [];
        if (! is_array($errors) || count($errors) === 0) {
            return '<span style="color:#8b8171">提交前后未捕获到 JS 运行报错</span>';
        }

        $text = implode("\n\n", array_map(fn ($e) => is_scalar($e) ? (string) $e : json_encode($e, JSON_UNESCAPED_UNICODE), $errors));

        return '<pre style="margin:0;padding:12px;border-radius:8px;background:rgba(184,59,42,.08);font-size:12px;white-space:pre-wrap;word-break:break-all">'.e($text).'</pre>';
    }
}
