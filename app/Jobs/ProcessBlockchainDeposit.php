<?php

namespace App\Jobs;

use App\Models\BlockchainDeposit;
use App\Services\DepositService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessBlockchainDeposit implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 10;

    public int $backoff = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public BlockchainDeposit $deposit,
        public int $confirmations
    ) {}

    /**
     * Execute the job.
     */
    public function handle(DepositService $depositService): void
    {
        $deposit = $this->deposit->fresh();
        if ($deposit === null) {
            return;
        }

        $depositService->updateConfirmations($deposit, $this->confirmations);
        $deposit = $deposit->fresh();

        if ($deposit->isConfirmed()) {
            $depositService->confirmDeposit($deposit);
        } else {
            $this->release($this->backoff);
        }
    }
}
