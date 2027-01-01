<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->default('职业资格考试');
            $table->string('short_name')->nullable();
            $table->text('description')->nullable();
            $table->string('exam_date', 10)->nullable();
            $table->integer('duration_min')->default(120);
            $table->double('pass_ratio')->default(0.6);
            $table->json('blueprint')->nullable();
            $table->string('source', 16)->default('manual');
            $table->string('color', 24)->default('vermilion');
            $table->timestamps();
        });

        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('position')->default(0);
            $table->timestamps();
            $table->index(['exam_id', 'position']);
        });

        Schema::create('knowledge_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('summary')->nullable();
            $table->smallInteger('importance')->default(2);
            $table->integer('position')->default(0);
            $table->timestamps();
            $table->index(['exam_id', 'chapter_id']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->smallInteger('difficulty')->default(2);
            $table->text('stem');
            $table->json('options')->nullable();
            $table->json('answer')->nullable();
            $table->text('explanation')->nullable();
            $table->text('reference_answer')->nullable();
            $table->string('source', 16)->default('manual');
            $table->unsignedBigInteger('variant_of')->nullable();
            $table->integer('uses')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index(['exam_id', 'type']);
        });

        Schema::create('question_knowledge_point', function (Blueprint $table) {
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_point_id')->constrained()->cascadeOnDelete();
            $table->primary(['question_id', 'knowledge_point_id']);
        });

        Schema::create('papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('kind', 20);
            $table->json('question_ids');
            $table->integer('duration_min')->default(30);
            $table->double('total_score')->default(0);
            $table->double('pass_score')->default(0);
            $table->json('score_rule')->nullable();
            $table->string('status', 16)->default('ready');
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['exam_id', 'created_at']);
        });

        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('in_progress');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->integer('duration_sec')->default(0);
            $table->json('answers')->nullable();
            $table->json('progress')->nullable();
            $table->double('score')->default(0);
            $table->double('total_score')->default(0);
            $table->integer('correct_count')->default(0);
            $table->integer('wrong_count')->default(0);
            $table->json('analysis')->nullable();
            $table->json('kp_effects')->nullable();
            $table->json('ai_analysis')->nullable();
            $table->timestamps();
            $table->index(['exam_id', 'status']);
        });

        Schema::create('mistakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->integer('wrong_count')->default(1);
            $table->timestamp('last_wrong_at')->nullable();
            $table->unsignedBigInteger('last_attempt_id')->nullable();
            $table->string('status', 16)->default('open');
            $table->smallInteger('resolve_streak')->default(0);
            $table->string('error_type', 24)->nullable();
            $table->text('note')->nullable();
            $table->json('history')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'question_id']);
        });

        Schema::create('kp_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_point_id')->constrained()->cascadeOnDelete();
            $table->integer('attempts')->default(0);
            $table->integer('correct')->default(0);
            $table->integer('correct_streak')->default(0);
            $table->double('mastery')->default(0);
            $table->string('level', 16)->default('untouched');
            $table->json('recent')->nullable();
            $table->json('srs')->nullable();
            $table->timestamp('last_practiced_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'knowledge_point_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('kp_states');
        Schema::dropIfExists('mistakes');
        Schema::dropIfExists('attempts');
        Schema::dropIfExists('papers');
        Schema::dropIfExists('question_knowledge_point');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('knowledge_points');
        Schema::dropIfExists('chapters');
        Schema::dropIfExists('exams');
    }
};
