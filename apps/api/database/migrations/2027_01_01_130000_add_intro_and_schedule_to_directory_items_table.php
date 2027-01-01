<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('directory_items', function (Blueprint $table) {
            // 考试介绍：{tagline, summary, facts: {label: value}, tips: []}
            $table->json('intro')->nullable()->after('note');
            // 最近一场考试信息：{year, title, registration, exam_date, exam_start, note, source, updated_at}
            $table->json('schedule')->nullable()->after('intro');
        });
    }

    public function down(): void
    {
        Schema::table('directory_items', function (Blueprint $table) {
            $table->dropColumn(['intro', 'schedule']);
        });
    }
};
