<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Jobs\ProcessWithdrawalJob;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use Illuminate\Support\Facades\DB;

class WithdrawalService
{
    public function __construct(
        private LedgerService $ledgerService
    ) {}

    /**
     * Reserve funds and create pending withdrawal. Dispatches ProcessWithdrawalJob.
     */
    public function requestWithdrawal(
        int $walletId,
        string $amount,
        string $toAddress,
        ?string $idempotencyKey = null
    ): CryptoTransaction {
        $amount = $this->normalizeAmount($amount);
        if (bccomp($amount, '0', 18) <= 0) {
            throw new \InvalidArgumentException('Withdrawal amount must be positive');
        }

        if ($idempotencyKey !== null) {
            $existing = CryptoTransaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($walletId, $amount, $toAddress, $idempotencyKey) {
            $wallet = CryptoWallet::where('id', $walletId)->lockForUpdate()->firstOrFail();
            $availableBalance = bcsub((string) $wallet->balance, (string) $wallet->locked_balance, 18);

            if (bccomp($availableBalance, $amount, 18) < 0) {
                throw new InsufficientBalanceException(
                    "Insufficient balance. Available: {$availableBalance}, Required: {$amount}"
                );
            }

            $lockedBalance = bcadd((string) $wallet->locked_balance, $amount, 18);
            $wallet->update(['locked_balance' => $lockedBalance]);

            $transaction = CryptoTransaction::create([
                'wallet_id' => $walletId,
                'type' => TransactionType::Withdrawal,
                'amount' => bcmul($amount, '-1', 18),
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance,
                'status' => TransactionStatus::Pending,
                'idempotency_key' => $idempotencyKey,
                'external_ref' => null,
                'metadata' => ['to_address' => $toAddress],
                'created_at' => now(),
            ]);

            ProcessWithdrawalJob::dispatch($transaction);

            return $transaction;
        });
    }

    /**
     * Complete withdrawal after successful blockchain send.
     */
    public function completeWithdrawal(CryptoTransaction $transaction, string $txHash): void
    {
        DB::transaction(function () use ($transaction, $txHash) {
            $tx = CryptoTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();
            if ($tx->status !== TransactionStatus::Pending) {
                return;
            }

            $wallet = CryptoWallet::where('id', $tx->wallet_id)->lockForUpdate()->firstOrFail();
            $amount = bcmul((string) $tx->amount, '-1', 18);

            $balanceBefore = $wallet->balance;
            $balanceAfter = bcsub((string) $balanceBefore, $amount, 18);
            $lockedBalance = bcsub((string) $wallet->locked_balance, $amount, 18);

            $wallet->update([
                'balance' => $balanceAfter,
                'locked_balance' => $lockedBalance,
            ]);

            $tx->update([
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'status' => TransactionStatus::Confirmed,
                'external_ref' => $txHash,
            ]);
        });
    }

    /**
     * Fail withdrawal and release locked funds.
     */
    public function failWithdrawal(CryptoTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $tx = CryptoTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();
            if ($tx->status !== TransactionStatus::Pending) {
                return;
            }

            $wallet = CryptoWallet::where('id', $tx->wallet_id)->lockForUpdate()->firstOrFail();
            $amount = bcmul((string) $tx->amount, '-1', 18);
            $lockedBalance = bcsub((string) $wallet->locked_balance, $amount, 18);

            $wallet->update(['locked_balance' => $lockedBalance]);
            $tx->update(['status' => TransactionStatus::Failed]);
        });
    }

    private function normalizeAmount(string $amount): string
    {
        $amount = trim($amount);
        if ($amount === '' || ! is_numeric($amount)) {
            throw new \InvalidArgumentException('Invalid amount');
        }

        return number_format((float) $amount, 18, '.', '');
    }
}
