<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CryptoWallet;
use App\Services\DepositService;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CryptoWalletController extends Controller
{
    public function __construct(
        private DepositService $depositService,
        private WithdrawalService $withdrawalService
    ) {}

    /**
     * Create or get wallet for currency.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'currency' => 'required|string|max:10',
        ]);

        $wallet = $this->depositService->getOrCreateWallet(
            $request->user()->id,
            $validated['currency']
        );

        return response()->json([
            'data' => $this->walletToArray($wallet),
        ], 201);
    }

    /**
     * List authenticated user's wallets.
     */
    public function index(Request $request): JsonResponse
    {
        $wallets = $request->user()->cryptoWallets()->get();

        return response()->json([
            'data' => $wallets->map(fn (CryptoWallet $w) => $this->walletToArray($w)),
        ]);
    }

    /**
     * Show a single wallet with transactions.
     */
    public function show(Request $request, CryptoWallet $wallet): JsonResponse
    {
        if ($wallet->user_id !== $request->user()->id) {
            abort(403);
        }

        $wallet->load('transactions');

        return response()->json([
            'data' => $this->walletToArray($wallet, true),
        ]);
    }

    /**
     * Request withdrawal from wallet.
     */
    public function withdraw(Request $request, CryptoWallet $wallet): JsonResponse
    {
        if ($wallet->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|string|numeric|min:0',
            'to_address' => 'required|string|max:128',
            'idempotency_key' => 'nullable|string|max:64',
        ]);

        try {
            $transaction = $this->withdrawalService->requestWithdrawal(
                walletId: $wallet->id,
                amount: $validated['amount'],
                toAddress: $validated['to_address'],
                idempotencyKey: $validated['idempotency_key'] ?? null
            );

            return response()->json([
                'data' => [
                    'transaction_id' => $transaction->id,
                    'status' => $transaction->status->value,
                    'amount' => $this->formatDecimal(abs((float) $transaction->amount)),
                    'to_address' => $transaction->metadata['to_address'] ?? null,
                ],
            ], 202);
        } catch (\App\Exceptions\InsufficientBalanceException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function walletToArray(CryptoWallet $wallet, bool $includeTransactions = false): array
    {
        $data = [
            'id' => $wallet->id,
            'currency' => $wallet->currency,
            'balance' => $this->formatDecimal($wallet->balance),
            'locked_balance' => $this->formatDecimal($wallet->locked_balance),
            'available_balance' => $this->formatDecimal($wallet->available_balance),
        ];

        if ($includeTransactions && $wallet->relationLoaded('transactions')) {
            $data['transactions'] = $wallet->transactions->map(fn ($t) => [
                'id' => $t->id,
                'type' => $t->type->value,
                'amount' => (string) $t->amount,
                'status' => $t->status->value,
                'created_at' => $t->created_at?->toIso8601String(),
            ]);
        }

        return $data;
    }

    private function formatDecimal(string|float $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 18, '.', ''), '0'), '.') ?: '0';
    }
}
