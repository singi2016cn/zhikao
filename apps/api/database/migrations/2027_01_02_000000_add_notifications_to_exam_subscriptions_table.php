<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_subscriptions', function (Blueprint $table) {
            $table->string('unsubscribe_token', 64)->nullable()->unique()->after('status');
            $table->json('notified_events')->nullable()->after('source');
            $table->timestamp('last_notified_at')->nullable()->after('notified_events');
        });

        // 为历史订阅补发退订令牌
        DB::table('exam_subscriptions')->whereNull('unsubscribe_token')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                DB::table('exam_subscriptions')
                    ->where('id', $row->id)
                    ->update(['unsubscribe_token' => Str::random(48)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('exam_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['unsubscribe_token']);
            $table->dropColumn(['unsubscribe_token', 'notified_events', 'last_notified_at']);
        });
    }
};
