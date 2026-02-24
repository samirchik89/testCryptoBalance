<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    /**
     * Credit (add) funds to a wallet.
     */
    public function credit(
        int $walletId,
        string $amount,
        TransactionType $type,
        ?string $idempotencyKey = null,
        ?string $externalRef = null,
        ?array $metadata = null
    ): CryptoTransaction {
        $amount = $this->normalizeAmount($amount);
        if (bccomp($amount, '0', 18) <= 0) {
            throw new \InvalidArgumentException('Credit amount must be positive');
        }

        if ($idempotencyKey !== null) {
            $existing = CryptoTransaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($walletId, $amount, $type, $idempotencyKey, $externalRef, $metadata) {
            $wallet = CryptoWallet::where('id', $walletId)->lockForUpdate()->firstOrFail();
            $balanceBefore = $wallet->balance;
            $balanceAfter = bcadd((string) $balanceBefore, $amount, 18);

            $wallet->update(['balance' => $balanceAfter]);

            return CryptoTransaction::create([
                'wallet_id' => $walletId,
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'status' => TransactionStatus::Confirmed,
                'idempotency_key' => $idempotencyKey,
                'external_ref' => $externalRef,
                'metadata' => $metadata,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Debit (subtract) funds from a wallet.
     */
    public function debit(
        int $walletId,
        string $amount,
        TransactionType $type,
        ?string $idempotencyKey = null,
        ?string $externalRef = null,
        ?array $metadata = null
    ): CryptoTransaction {
        $amount = $this->normalizeAmount($amount);
        if (bccomp($amount, '0', 18) <= 0) {
            throw new \InvalidArgumentException('Debit amount must be positive');
        }

        if ($idempotencyKey !== null) {
            $existing = CryptoTransaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($walletId, $amount, $type, $idempotencyKey, $externalRef, $metadata) {
            $wallet = CryptoWallet::where('id', $walletId)->lockForUpdate()->firstOrFail();
            $availableBalance = bcsub((string) $wallet->balance, (string) $wallet->locked_balance, 18);

            if (bccomp($availableBalance, $amount, 18) < 0) {
                throw new InsufficientBalanceException(
                    "Insufficient balance. Available: {$availableBalance}, Required: {$amount}"
                );
            }

            $balanceBefore = $wallet->balance;
            $balanceAfter = bcsub((string) $balanceBefore, $amount, 18);

            $wallet->update(['balance' => $balanceAfter]);

            return CryptoTransaction::create([
                'wallet_id' => $walletId,
                'type' => $type,
                'amount' => bcmul($amount, '-1', 18),
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'status' => TransactionStatus::Confirmed,
                'idempotency_key' => $idempotencyKey,
                'external_ref' => $externalRef,
                'metadata' => $metadata,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Transfer funds between two wallets.
     */
    public function transfer(
        int $fromWalletId,
        int $toWalletId,
        string $amount,
        ?string $idempotencyKey = null,
        ?array $metadata = null
    ): array {
        $amount = $this->normalizeAmount($amount);
        if (bccomp($amount, '0', 18) <= 0) {
            throw new \InvalidArgumentException('Transfer amount must be positive');
        }

        if ($fromWalletId === $toWalletId) {
            throw new \InvalidArgumentException('Cannot transfer to the same wallet');
        }

        if ($idempotencyKey !== null) {
            $debitRef = "{$idempotencyKey}-debit";
            $creditRef = "{$idempotencyKey}-credit";
            $existingDebit = CryptoTransaction::where('idempotency_key', $debitRef)->first();
            if ($existingDebit !== null) {
                $credit = CryptoTransaction::where('idempotency_key', $creditRef)->firstOrFail();

                return [$existingDebit, $credit];
            }
        }

        return DB::transaction(function () use ($fromWalletId, $toWalletId, $amount, $idempotencyKey, $metadata) {
            $fromWallet = CryptoWallet::where('id', $fromWalletId)->lockForUpdate()->firstOrFail();
            $toWallet = CryptoWallet::where('id', $toWalletId)->lockForUpdate()->firstOrFail();

            $availableBalance = bcsub((string) $fromWallet->balance, (string) $fromWallet->locked_balance, 18);
            if (bccomp($availableBalance, $amount, 18) < 0) {
                throw new InsufficientBalanceException(
                    "Insufficient balance. Available: {$availableBalance}, Required: {$amount}"
                );
            }

            $fromBalanceBefore = $fromWallet->balance;
            $fromBalanceAfter = bcsub((string) $fromBalanceBefore, $amount, 18);

            $toBalanceBefore = $toWallet->balance;
            $toBalanceAfter = bcadd((string) $toBalanceBefore, $amount, 18);

            $fromWallet->update(['balance' => $fromBalanceAfter]);
            $toWallet->update(['balance' => $toBalanceAfter]);

            $debitRef = $idempotencyKey ? "{$idempotencyKey}-debit" : null;
            $creditRef = $idempotencyKey ? "{$idempotencyKey}-credit" : null;

            $debit = CryptoTransaction::create([
                'wallet_id' => $fromWalletId,
                'type' => TransactionType::Payment,
                'amount' => bcmul($amount, '-1', 18),
                'balance_before' => $fromBalanceBefore,
                'balance_after' => $fromBalanceAfter,
                'status' => TransactionStatus::Confirmed,
                'idempotency_key' => $debitRef,
                'external_ref' => $idempotencyKey,
                'metadata' => array_merge($metadata ?? [], ['to_wallet_id' => $toWalletId]),
                'created_at' => now(),
            ]);

            $credit = CryptoTransaction::create([
                'wallet_id' => $toWalletId,
                'type' => TransactionType::Payment,
                'amount' => $amount,
                'balance_before' => $toBalanceBefore,
                'balance_after' => $toBalanceAfter,
                'status' => TransactionStatus::Confirmed,
                'idempotency_key' => $creditRef,
                'external_ref' => $idempotencyKey,
                'metadata' => array_merge($metadata ?? [], ['from_wallet_id' => $fromWalletId]),
                'created_at' => now(),
            ]);

            return [$debit, $credit];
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
