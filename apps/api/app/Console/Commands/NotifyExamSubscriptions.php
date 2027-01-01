<?php

namespace App\Console\Commands;

use App\Mail\ExamSubscriptionMail;
use App\Models\ExamSubscription;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NotifyExamSubscriptions extends Command
{
    protected $signature = 'subscriptions:notify
        {--days=14 : 距离考试开考多少天内发送提醒}
        {--dry-run : 只输出将要发送的名单，不真正发信}';

    protected $description = '向订阅了即将开考考试的用户发送报名 / 考试提醒邮件（同一考试节点只提醒一次）';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $today = now()->startOfDay();
        $limit = $today->copy()->addDays($days);

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        ExamSubscription::query()
            ->where('status', 'active')
            ->with(['directoryItem', 'exam'])
            ->chunkById(100, function ($subscriptions) use ($days, $dryRun, $today, $limit, &$sent, &$failed, &$skipped) {
                foreach ($subscriptions as $subscription) {
                    $rawStart = $subscription->directoryItem?->schedule['exam_start'] ?? null;
                    if (! is_string($rawStart) || trim($rawStart) === '') {
                        continue;
                    }

                    try {
                        $startDate = Carbon::parse($rawStart)->startOfDay();
                    } catch (Throwable) {
                        continue;
                    }

                    if ($startDate->lt($today) || $startDate->gt($limit)) {
                        continue;
                    }

                    $event = $startDate->format('Y-m-d').':'.$days;
                    $notified = is_array($subscription->notified_events) ? $subscription->notified_events : [];
                    if (in_array($event, $notified, true)) {
                        $skipped++;

                        continue;
                    }

                    if ($dryRun) {
                        $this->line("[dry-run] {$subscription->email} → {$startDate->toDateString()}（{$days} 天窗口）");
                        $sent++;

                        continue;
                    }

                    try {
                        Mail::to($subscription->email)->send(
                            new ExamSubscriptionMail($subscription, 'reminder', $startDate->toDateString())
                        );
                        $notified[] = $event;
                        $subscription->update([
                            'notified_events' => $notified,
                            'last_notified_at' => now(),
                        ]);
                        $sent++;
                    } catch (Throwable $e) {
                        Log::warning('订阅提醒邮件发送失败', [
                            'subscription_id' => $subscription->id,
                            'event' => $event,
                            'error' => $e->getMessage(),
                        ]);
                        $failed++;
                    }
                }
            });

        $prefix = $dryRun ? '[dry-run] ' : '';
        $this->info("{$prefix}订阅提醒处理完成：成功 {$sent} 封，失败 {$failed} 封，已提醒跳过 {$skipped} 条。");

        return self::SUCCESS;
    }
}
