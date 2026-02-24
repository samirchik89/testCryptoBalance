<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessBlockchainDeposit;
use App\Models\BlockchainDeposit;
use App\Services\DepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook endpoint for blockchain deposit notifications.
 * In production, secure this with signature verification.
 */
class DepositWebhookController extends Controller
{
    public function __construct(
        private DepositService $depositService
    ) {}

    /**
     * Handle incoming deposit webhook (e.g. from blockchain node or payment provider).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'currency' => 'required|string|max:10',
            'tx_hash' => 'required|string|max:128',
            'amount' => 'required|string|numeric|min:0',
            'confirmations' => 'nullable|integer|min:0',
            'required_confirmations' => 'nullable|integer|min:1',
        ]);

        try {
            $wallet = $this->depositService->getOrCreateWallet(
                $validated['user_id'],
                $validated['currency']
            );

            $deposit = $this->depositService->registerDeposit(
                walletId: $wallet->id,
                txHash: $validated['tx_hash'],
                amount: $validated['amount'],
                confirmations: $validated['confirmations'] ?? 0,
                requiredConfirmations: $validated['required_confirmations'] ?? 6
            );

            ProcessBlockchainDeposit::dispatch(
                $deposit,
                $validated['confirmations'] ?? 0
            );

            return response()->json([
                'data' => [
                    'deposit_id' => $deposit->id,
                    'status' => $deposit->status->value,
                    'confirmations' => $deposit->confirmations,
                ],
            ], 202);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Failed to process deposit'], 500);
        }
    }
}
