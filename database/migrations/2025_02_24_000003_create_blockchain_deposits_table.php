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
        Schema::create('blockchain_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('crypto_wallets')->cascadeOnDelete();
            $table->string('tx_hash', 128);
            $table->decimal('amount', 36, 18);
            $table->unsignedInteger('confirmations')->default(0);
            $table->unsignedInteger('required_confirmations')->default(6);
            $table->string('status', 32)->default('pending');
            $table->timestamps();

            $table->unique('tx_hash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('blockchain_deposits');
    }
};
