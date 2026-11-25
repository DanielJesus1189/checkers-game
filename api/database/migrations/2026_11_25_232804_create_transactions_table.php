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
        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('status', 32)->default('pending');
            $table->integer('amount');
            $table->integer('balance_after');
            $table->integer('fee')->default(0);
            $table->integer('euro_value')->nullable();
            $table->string('payment_type', 16)->nullable();
            $table->string('payment_reference', 255)->nullable();
            $table->unsignedBigInteger('game_id')->nullable();
            $table->unsignedBigInteger('tournament_id')->nullable();
            $table->string('idempotency_key', 255)->nullable()->unique();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'type']);
            $table->index(['user_id', 'status']);
            $table->index('game_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
