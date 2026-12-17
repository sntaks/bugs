<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payout_budgets', function (Blueprint $table) {
            $table->id();
            $table->decimal('cap', 12, 2);
            $table->decimal('spent', 12, 2)->default(0);
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('reached_at')->nullable();
            $table->timestamps();
        });

        DB::table('payout_budgets')->insert([
            'cap' => 20000,
            'spent' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payout_budgets');
    }
};
