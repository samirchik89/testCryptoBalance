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
        Schema::create('crypto_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('crypto_wallets')->cascadeOnDelete();
            $table->string('type', 32);
            $table->decimal('amount', 36, 18);
            $table->decimal('balance_before', 36, 18);
            $table->decimal('balance_after', 36, 18);
            $table->string('status', 32);
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('external_ref', 128)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');

            $table->index(['external_ref', 'type']);
            $table->index(['wallet_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crypto_transactions');
    }
};
