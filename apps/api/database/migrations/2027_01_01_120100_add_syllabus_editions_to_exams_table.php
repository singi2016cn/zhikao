<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // 按年份区分的大纲与教材版本说明：[{year, label, note, changes: [], kp_notes: {知识点名: 当年讲义}, chapter_notes: {章节名: 当年重点}}]
            $table->json('syllabus_editions')->nullable()->after('blueprint');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('syllabus_editions');
        });
    }
};
