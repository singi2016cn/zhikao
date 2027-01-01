<?php

namespace App\Console\Commands;

use App\Models\Feedback;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneFeedbacks extends Command
{
    protected $signature = 'feedback:prune {--days=180 : 已处理反馈记录保留天数}';

    protected $description = '清理已处理的历史反馈记录与未被引用的截图文件，控制磁盘占用';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $old = Feedback::query()
            ->whereIn('status', ['resolved', 'closed'])
            ->where(function ($query) use ($cutoff) {
                $query->where('resolved_at', '<', $cutoff)
                    ->orWhere(function ($inner) use ($cutoff) {
                        $inner->whereNull('resolved_at')->where('updated_at', '<', $cutoff);
                    });
            })
            ->get();

        foreach ($old as $feedback) {
            // Feedback 模型的 deleting 钩子会同步删除截图文件
            $feedback->delete();
        }

        $referenced = [];
        foreach (Feedback::query()->whereNotNull('images')->cursor() as $feedback) {
            foreach ((array) $feedback->images as $path) {
                $referenced[$path] = true;
            }
        }

        $orphans = 0;
        $disk = Storage::disk('public');
        foreach ($disk->allFiles('feedbacks') as $path) {
            if (isset($referenced[$path])) {
                continue;
            }
            // 刚上传还没写入数据库的截图不清理
            if ($disk->lastModified($path) > now()->subDay()->getTimestamp()) {
                continue;
            }
            $disk->delete($path);
            $orphans++;
        }

        $this->info("已清理已处理反馈 {$old->count()} 条、孤儿截图 {$orphans} 张。");

        return self::SUCCESS;
    }
}
