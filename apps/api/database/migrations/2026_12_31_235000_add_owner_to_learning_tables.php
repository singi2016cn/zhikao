<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 学习数据归属：登录用户（user_id）或浏览器匿名访客（guest_id，前端 localStorage 中的随机标识）。
 * 两者都为 NULL 的历史行视为「公共/遗留」数据桶（仅无任何身份标识的请求可见）。
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['attempts', 'papers', 'mistakes', 'kp_states'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->string('guest_id', 64)->nullable();
                $t->index(['user_id', 'exam_id']);
                $t->index(['guest_id', 'exam_id']);
            });
        }

        // 唯一约束改成「按归属唯一」：Postgres 中 NULL 不参与唯一冲突，故用部分唯一索引
        Schema::table('mistakes', function (Blueprint $t) {
            $t->dropUnique(['exam_id', 'question_id']);
        });
        Schema::table('kp_states', function (Blueprint $t) {
            $t->dropUnique(['exam_id', 'knowledge_point_id']);
        });

        DB::statement('CREATE UNIQUE INDEX mistakes_owner_user_unique ON mistakes (user_id, exam_id, question_id) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX mistakes_owner_guest_unique ON mistakes (guest_id, exam_id, question_id) WHERE guest_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX kp_states_owner_user_unique ON kp_states (user_id, exam_id, knowledge_point_id) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX kp_states_owner_guest_unique ON kp_states (guest_id, exam_id, knowledge_point_id) WHERE guest_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS mistakes_owner_user_unique');
        DB::statement('DROP INDEX IF EXISTS mistakes_owner_guest_unique');
        DB::statement('DROP INDEX IF EXISTS kp_states_owner_user_unique');
        DB::statement('DROP INDEX IF EXISTS kp_states_owner_guest_unique');

        Schema::table('mistakes', function (Blueprint $t) {
            $t->unique(['exam_id', 'question_id']);
        });
        Schema::table('kp_states', function (Blueprint $t) {
            $t->unique(['exam_id', 'knowledge_point_id']);
        });

        foreach (['attempts', 'papers', 'mistakes', 'kp_states'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['user_id', 'exam_id']);
                $t->dropIndex(['guest_id', 'exam_id']);
                $t->dropConstrainedForeignId('user_id');
                $t->dropColumn('guest_id');
            });
        }
    }
};
