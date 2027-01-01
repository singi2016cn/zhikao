<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->smallInteger('year')->nullable()->after('difficulty');
            $table->index(['exam_id', 'year']);
        });

        Schema::table('papers', function (Blueprint $table) {
            $table->smallInteger('year')->nullable()->after('kind');
            $table->index(['exam_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::table('papers', function (Blueprint $table) {
            $table->dropIndex(['exam_id', 'year']);
            $table->dropColumn('year');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['exam_id', 'year']);
            $table->dropColumn('year');
        });
    }
};
