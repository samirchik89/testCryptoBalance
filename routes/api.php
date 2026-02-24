<?php

use App\Http\Controllers\Api\CryptoWalletController;
use App\Http\Controllers\Api\DepositWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/deposit', DepositWebhookController::class);

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('wallets', CryptoWalletController::class)->only(['index', 'show', 'store']);
    Route::post('wallets/{wallet}/withdraw', [CryptoWalletController::class, 'withdraw']);
});
