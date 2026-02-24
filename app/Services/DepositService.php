<?php

namespace App\Services;

use App\Enums\BlockchainDepositStatus;
use App\Enums\TransactionType;
use App\Models\BlockchainDeposit;
use App\Models\CryptoWallet;
use Illuminate\Support\Facades\DB;

class DepositService
{
    public function __construct(
        private LedgerService $ledgerService
    ) {}

    /**
     * Register a new blockchain deposit (from webhook or scanner).
     * Creates a pending deposit record. Use ProcessBlockchainDeposit job to confirm.
     */
    public function registerDeposit(
        int $walletId,
        string $txHash,
        string $amount,
        int $confirmations = 0,
        int $requiredConfirmations = 6
    ): BlockchainDeposit {
        return DB::transaction(function () use ($walletId, $txHash, $amount, $confirmations, $requiredConfirmations) {
            $existing = BlockchainDeposit::where('tx_hash', $txHash)->first();
            if ($existing !== null) {
                return $existing;
            }

            return BlockchainDeposit::create([
                'wallet_id' => $walletId,
                'tx_hash' => $txHash,
                'amount' => $amount,
                'confirmations' => $confirmations,
                'required_confirmations' => $requiredConfirmations,
                'status' => BlockchainDepositStatus::Pending,
            ]);
        });
    }

    /**
     * Update confirmations for a deposit. Call when new block is mined.
     */
    public function updateConfirmations(BlockchainDeposit $deposit, int $confirmations): BlockchainDeposit
    {
        $deposit->update(['confirmations' => $confirmations]);

        return $deposit->fresh();
    }

    /**
     * Credit wallet when deposit has enough confirmations.
     * Called by ProcessBlockchainDeposit job.
     */
    public function confirmDeposit(BlockchainDeposit $deposit): void
    {
        if ($deposit->status !== BlockchainDepositStatus::Pending) {
            return;
        }

        if ($deposit->confirmations < $deposit->required_confirmations) {
            return;
        }

        DB::transaction(function () use ($deposit) {
            $deposit = BlockchainDeposit::where('id', $deposit->id)->lockForUpdate()->firstOrFail();
            if ($deposit->status !== BlockchainDepositStatus::Pending) {
                return;
            }

            $deposit->update(['status' => BlockchainDepositStatus::Confirmed]);

            $this->ledgerService->credit(
                walletId: $deposit->wallet_id,
                amount: (string) $deposit->amount,
                type: TransactionType::Deposit,
                idempotencyKey: 'deposit-' . $deposit->tx_hash,
                externalRef: $deposit->tx_hash,
                metadata: [
                    'confirmations' => $deposit->confirmations,
                    'blockchain_deposit_id' => $deposit->id,
                ]
            );
        });
    }

    /**
     * Get or create wallet for user and currency.
     */
    public function getOrCreateWallet(int $userId, string $currency): CryptoWallet
    {
        return CryptoWallet::firstOrCreate(
            ['user_id' => $userId, 'currency' => $currency],
            ['balance' => 0, 'locked_balance' => 0]
        );
    }
}
