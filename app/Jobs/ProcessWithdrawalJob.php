<?php

namespace App\Jobs;

use App\Contracts\BlockchainClientInterface;
use App\Enums\TransactionStatus;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Services\WithdrawalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWithdrawalJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $backoff = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public CryptoTransaction $transaction
    ) {}

    /**
     * Execute the job.
     */
    public function handle(WithdrawalService $withdrawalService, BlockchainClientInterface $blockchainClient): void
    {
        $transaction = $this->transaction->fresh();
        if ($transaction === null || $transaction->status !== TransactionStatus::Pending) {
            return;
        }

        $wallet = CryptoWallet::find($transaction->wallet_id);
        if ($wallet === null) {
            return;
        }

        $amount = bcmul((string) $transaction->amount, '-1', 18);
        $toAddress = $transaction->metadata['to_address'] ?? '';

        if (empty($toAddress)) {
            $withdrawalService->failWithdrawal($transaction);
            Log::warning('ProcessWithdrawalJob: Missing to_address in transaction metadata', [
                'transaction_id' => $transaction->id,
            ]);

            return;
        }

        try {
            $result = $blockchainClient->send($wallet->currency, $amount, $toAddress);

            if ($result !== null && isset($result['tx_hash'])) {
                $withdrawalService->completeWithdrawal($transaction, $result['tx_hash']);
            } else {
                $withdrawalService->failWithdrawal($transaction);
                $this->release($this->backoff);
            }
        } catch (\Throwable $e) {
            Log::error('ProcessWithdrawalJob: Blockchain send failed', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
            $withdrawalService->failWithdrawal($transaction);
        }
    }
}
