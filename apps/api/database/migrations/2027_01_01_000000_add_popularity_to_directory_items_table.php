<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('directory_items', function (Blueprint $table) {
            // 热门程度排名：1 = 最热门；留空表示暂未参与排序
            $table->unsignedSmallInteger('popularity')->nullable()->after('sort');
            $table->index('popularity');
        });
    }

    public function down(): void
    {
        Schema::table('directory_items', function (Blueprint $table) {
            $table->dropIndex(['popularity']);
            $table->dropColumn('popularity');
        });
    }
};
