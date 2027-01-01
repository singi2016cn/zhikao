<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedbacks', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('suggestion'); // suggestion 功能建议 / bug Bug 反馈
            $table->string('status', 20)->default('open'); // open 待处理 / processing 处理中 / resolved 已修复 / closed 已关闭
            $table->text('description');
            $table->string('contact', 120)->nullable();
            $table->json('context')->nullable(); // 页面 URL、UA、视口、主题、当前考试、最近 JS 报错等现场上下文
            $table->json('images')->nullable(); // 存储在 public 磁盘 feedbacks/ 目录下的图片相对路径（含自动截图）
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_id', 64)->nullable();
            $table->text('admin_note')->nullable(); // 管理员处理/修复备注
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index('guest_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedbacks');
    }
};
