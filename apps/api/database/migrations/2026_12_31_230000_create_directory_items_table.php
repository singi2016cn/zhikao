<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 《国家职业资格目录（2021年版）》全部条目（含 2026 年新纳入的养老服务师）
        Schema::create('directory_items', function (Blueprint $table) {
            $table->id();
            $table->string('track', 8);                 // tech 专业技术人员 | skill 技能人员
            $table->integer('seq');                     // 目录序号（各大类内从 1 开始）
            $table->string('qualification_type', 16);   // admission 准入类 | evaluation 水平评价类
            $table->string('name');
            $table->string('department')->nullable();   // 实施部门（单位）
            $table->json('subitems')->nullable();       // 子项 / 工种
            $table->text('note')->nullable();           // 备注（拟调整、新增说明等）
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->unique(['track', 'seq']);
        });

        Schema::table('exams', function (Blueprint $table) {
            $table->foreignId('directory_item_id')->nullable()->constrained('directory_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('directory_item_id');
        });
        Schema::dropIfExists('directory_items');
    }
};
