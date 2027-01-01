<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 每日清理已处理的历史反馈与未被引用的截图文件，控制 public 磁盘占用
Schedule::command('feedback:prune')->dailyAt('03:30');

// 每日检查临近开考的订阅，发送考试提醒邮件
Schedule::command('subscriptions:notify')->dailyAt('09:00');
