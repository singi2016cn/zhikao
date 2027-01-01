<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 用户「想学习的考试」清单：记录点击开始学习的考试，个人中心工作台只展示清单内的考试。
 * 归属同样区分登录用户（user_id）与浏览器游客（guest_id）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_id', 64)->nullable();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('click_count')->default(1);
            $table->timestamp('last_clicked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'exam_id']);
            $table->index(['guest_id', 'exam_id']);
        });

        DB::statement('CREATE UNIQUE INDEX exam_interests_owner_user_unique ON exam_interests (user_id, exam_id) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX exam_interests_owner_guest_unique ON exam_interests (guest_id, exam_id) WHERE guest_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS exam_interests_owner_user_unique');
        DB::statement('DROP INDEX IF EXISTS exam_interests_owner_guest_unique');
        Schema::dropIfExists('exam_interests');
    }
};
