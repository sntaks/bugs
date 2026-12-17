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
        Schema::table('bugs', function (Blueprint $table) {
            $table->timestamp('reward_confirmed_at')->nullable()->after('final_amount');
            $table->foreignId('reward_confirmed_by')->nullable()->after('reward_confirmed_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bugs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reward_confirmed_by');
            $table->dropColumn('reward_confirmed_at');
        });
    }
};
