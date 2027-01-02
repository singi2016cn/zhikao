<?php

namespace App\Filament\Resources\Feedbacks;

use App\Mail\FeedbackReplyMail;
use App\Models\Feedback;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class FeedbackActions
{
    /** 打开反馈发生时的原始页面 URL */
    public static function openOriginal(): Action
    {
        return Action::make('openOriginal')
            ->label('还原现场（原页面）')
            ->icon('heroicon-o-arrow-top-right-on-square')
            ->color('info')
            ->url(fn (Feedback $record): ?string => self::safeOriginalUrl($record))
            ->openUrlInNewTab()
            ->visible(fn (Feedback $record): bool => self::safeOriginalUrl($record) !== null);
    }

    /** 在当前部署的前台环境打开相同路径（便于本地复现生产反馈） */
    public static function openLocal(): Action
    {
        return Action::make('openLocal')
            ->label('在本地环境还原')
            ->icon('heroicon-o-play-circle')
            ->color('gray')
            ->url(fn (Feedback $record): ?string => self::localUrl($record))
            ->openUrlInNewTab()
            ->visible(fn (Feedback $record): bool => self::localUrl($record) !== null);
    }

    public static function startProcessing(): Action
    {
        return Action::make('startProcessing')
            ->label('开始处理')
            ->icon('heroicon-o-play')
            ->color('warning')
            ->visible(fn (Feedback $record): bool => $record->status === 'open')
            ->action(function (Feedback $record) {
                $record->update(['status' => 'processing']);
                Notification::make()->title('已标记为处理中')->success()->send();
            });
    }

    public static function resolve(): Action
    {
        return Action::make('resolve')
            ->label('标记已修复')
            ->icon('heroicon-o-wrench-screwdriver')
            ->color('success')
            ->visible(fn (Feedback $record): bool => $record->status !== 'resolved')
            ->fillForm(fn (Feedback $record): array => [
                'admin_note' => $record->admin_note ?? '',
                'notify_user' => $record->replyEmail() !== null && $record->replied_at === null,
            ])
            ->schema([
                Textarea::make('admin_note')
                    ->label('处理 / 修复说明')
                    ->rows(4)
                    ->maxLength(2000)
                    ->placeholder('例如：原因是 xxx，已在 xxx 修复 / 已上线版本 v...'),
                Checkbox::make('notify_user')
                    ->label('处理完成后邮件回复提交者')
                    ->helperText(fn (Feedback $record): string => '将发送到：'.$record->replyEmail())
                    ->visible(fn (Feedback $record): bool => $record->replyEmail() !== null),
            ])
            ->action(function (Feedback $record, array $data) {
                $note = trim((string) ($data['admin_note'] ?? ''));
                $record->update([
                    'status' => 'resolved',
                    'resolved_at' => now(),
                    'admin_note' => $note !== '' ? $note : $record->admin_note,
                ]);

                $mailSent = false;
                $mailError = null;
                $email = $record->replyEmail();
                if (($data['notify_user'] ?? false) && $email !== null) {
                    try {
                        Mail::to($email)->send(new FeedbackReplyMail($record->fresh()));
                        $record->update(['replied_at' => now()]);
                        $mailSent = true;
                    } catch (Throwable $e) {
                        Log::warning('反馈回复邮件发送失败', ['feedback_id' => $record->id, 'error' => $e->getMessage()]);
                        $mailError = $e->getMessage();
                    }
                }

                $notification = Notification::make()->title('反馈已标记为已修复');
                if ($mailSent) {
                    $notification->body("已发送处理结果邮件到 {$email}")->success();
                } elseif ($mailError !== null) {
                    $notification->body("邮件发送失败：{$mailError}")->warning();
                } else {
                    $notification->success();
                }
                $notification->send();
            });
    }

    public static function reopen(): Action
    {
        return Action::make('reopen')
            ->label('重新打开')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (Feedback $record): bool => $record->status !== 'open')
            ->action(function (Feedback $record) {
                $record->update(['status' => 'open', 'resolved_at' => null]);
                Notification::make()->title('已重新打开该反馈')->success()->send();
            });
    }

    public static function safeOriginalUrl(Feedback $record): ?string
    {
        $url = $record->context['url'] ?? null;
        if (! is_string($url) || $url === '') {
            return null;
        }

        return preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    public static function localUrl(Feedback $record): ?string
    {
        $path = $record->context['path'] ?? null;
        if (! is_string($path) || $path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        $base = rtrim((string) env('WEB_APP_URL', 'http://127.0.0.1:3000'), '/');

        return $base.$path;
    }
}
