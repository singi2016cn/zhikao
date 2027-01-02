<?php

use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\AttemptController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\ExamController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\MasteryController;
use App\Http\Controllers\Api\MistakeController;
use App\Http\Controllers\Api\MyExamController;
use App\Http\Controllers\Api\PaperController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => [
    'ok' => true,
    'app' => 'zhikao-api',
    'name' => config('app.name'),
    'time' => now()->toIso8601String(),
]);

// 前台账号：可匿名体验，登录后把浏览器里的游客进度合并进账号
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:60,1');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:60,1');
Route::post('/auth/logout', [AuthController::class, 'logout']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
Route::get('/auth/me', [AuthController::class, 'me']);
Route::get('/auth/guest-summary', [AuthController::class, 'guestSummary']);
Route::delete('/account', [AuthController::class, 'destroyAccount'])->middleware('throttle:10,1');

// 前台「建议 / Bug 反馈」：自动附带上下文，用所有者 GitHub Token 创建 Issue
Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:10,1');

// 考试报名提醒 / 最新信息邮箱订阅
Route::post('/subscriptions', [SubscriptionController::class, 'store'])->middleware('throttle:10,1');
Route::get('/subscriptions/unsubscribe', [SubscriptionController::class, 'unsubscribeInfo'])->middleware('throttle:30,1');
Route::post('/subscriptions/unsubscribe', [SubscriptionController::class, 'unsubscribe'])->middleware('throttle:30,1');

Route::get('/dashboard', [DashboardController::class, 'show']);
Route::get('/home', [HomeController::class, 'show']);
Route::get('/directory', [DirectoryController::class, 'show']);
// 以下为管理类接口：仅管理员 Bearer Token 可访问
Route::middleware('admin.api')->group(function () {
    Route::post('/ai/outline', [AiController::class, 'outline'])->middleware('throttle:20,1');
    Route::put('/settings/ai', [SettingsController::class, 'aiUpdate']);
    Route::post('/settings/ai/test', [SettingsController::class, 'aiTest'])->middleware('throttle:20,1');
    Route::get('/export', [SettingsController::class, 'export']);
});

Route::apiResource('exams', ExamController::class);
// 我的学习清单：点击「开始学习」记录想学的考试，工作台只展示清单内考试
Route::get('/my-exams', [MyExamController::class, 'index']);
Route::post('/exams/{exam}/study-click', [MyExamController::class, 'click']);
Route::delete('/my-exams/{exam}', [MyExamController::class, 'destroy']);
Route::post('/exams/{exam}/reset-progress', [ExamController::class, 'resetProgress']);
Route::get('/exams/{exam}/mastery', [MasteryController::class, 'show']);
Route::get('/exams/{exam}/review', [ReviewController::class, 'show']);
Route::get('/exams/{exam}/papers', [PaperController::class, 'index']);
Route::post('/exams/{exam}/papers', [PaperController::class, 'store'])->middleware('throttle:60,1');
Route::post('/exams/{exam}/papers/ai', [PaperController::class, 'ai'])->middleware('throttle:30,1');
Route::get('/exams/{exam}/mistakes', [MistakeController::class, 'index']);

Route::get('/papers/{paper}', [PaperController::class, 'show']);
Route::delete('/papers/{paper}', [PaperController::class, 'destroy']);
Route::post('/papers/{paper}/start', [AttemptController::class, 'start']);

Route::get('/attempts/{attempt}', [AttemptController::class, 'show']);
Route::post('/attempts/{attempt}/progress', [AttemptController::class, 'progress']);
Route::post('/attempts/{attempt}/submit', [AttemptController::class, 'submit']);
Route::post('/attempts/{attempt}/ai-analysis', [AttemptController::class, 'aiAnalysis'])->middleware('throttle:20,1');

Route::patch('/mistakes/{mistake}', [MistakeController::class, 'update']);
Route::delete('/mistakes/{mistake}', [MistakeController::class, 'destroy']);

Route::get('/settings/ai', [SettingsController::class, 'aiShow']);
