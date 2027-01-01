<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directory_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 191);
            $table->string('status', 20)->default('active'); // active 订阅中 / unsubscribed 已退订
            $table->string('source', 40)->nullable(); // 来源：landing 等
            $table->timestamps();

            $table->index(['directory_item_id', 'email']);
            $table->index('exam_id');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_subscriptions');
    }
};
