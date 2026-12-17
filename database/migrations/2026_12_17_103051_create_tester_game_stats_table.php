<?php

use App\Models\User;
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
        Schema::create('tester_game_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('game_code', 50);
            $table->string('game_name');
            $table->unsignedInteger('rounds')->default(0);
            $table->decimal('stake', 12, 2)->default(0);
            $table->decimal('payout', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'date', 'game_code']);
            $table->index(['date', 'game_code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tester_game_stats');
    }
};
