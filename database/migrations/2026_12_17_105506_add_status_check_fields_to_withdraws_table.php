<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('withdraws', function (Blueprint $table) {
            $table->string('originator_conversation_id')->nullable()->after('conversation_id');
            $table->timestamp('sent_at')->nullable()->after('originator_conversation_id');
            $table->string('status_query_conversation_id')->nullable()->index()->after('sent_at');
            $table->timestamp('status_checked_at')->nullable()->after('status_query_conversation_id');
            $table->unsignedTinyInteger('status_check_count')->default(0)->after('status_checked_at');
            $table->timestamp('flagged_at')->nullable()->after('status_check_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('withdraws', function (Blueprint $table) {
            $table->dropIndex(['status_query_conversation_id']);
            $table->dropColumn(['originator_conversation_id', 'sent_at', 'status_query_conversation_id', 'status_checked_at', 'status_check_count', 'flagged_at']);
        });
    }
};
