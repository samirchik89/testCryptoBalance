<?php

namespace Tests\Unit;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LedgerServiceTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $ledger;

    private User $user;

    private CryptoWallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(LedgerService::class);
        $this->user = User::factory()->create();
        $this->wallet = CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'balance' => '10',
            'locked_balance' => '0',
        ]);
    }

    public function test_credit_increases_balance(): void
    {
        $tx = $this->ledger->credit(
            $this->wallet->id,
            '1.5',
            TransactionType::Deposit,
            null,
            'tx-123',
            ['source' => 'test']
        );

        $this->wallet->refresh();
        $this->assertSame('11.500000000000000000', (string) $this->wallet->balance);
        $this->assertSame(TransactionStatus::Confirmed, $tx->status);
        $this->assertSame(TransactionType::Deposit, $tx->type);
        $this->assertSame('1.500000000000000000', (string) $tx->amount);
        $this->assertSame('10.000000000000000000', (string) $tx->balance_before);
        $this->assertSame('11.500000000000000000', (string) $tx->balance_after);
    }

    public function test_debit_decreases_balance(): void
    {
        $tx = $this->ledger->debit(
            $this->wallet->id,
            '2',
            TransactionType::Withdrawal,
            null,
            null,
            ['address' => '0x123']
        );

        $this->wallet->refresh();
        $this->assertSame('8.000000000000000000', (string) $this->wallet->balance);
        $this->assertSame(TransactionStatus::Confirmed, $tx->status);
        $this->assertSame('-2.000000000000000000', (string) $tx->amount);
    }

    public function test_debit_throws_when_insufficient_balance(): void
    {
        $this->expectException(InsufficientBalanceException::class);

        $this->ledger->debit(
            $this->wallet->id,
            '100',
            TransactionType::Withdrawal
        );
    }

    public function test_debit_respects_locked_balance(): void
    {
        $this->wallet->update(['balance' => '10', 'locked_balance' => '8']);
        $available = '2';

        $this->expectException(InsufficientBalanceException::class);
        $this->ledger->debit($this->wallet->id, '5', TransactionType::Withdrawal);
    }

    public function test_idempotency_returns_existing_transaction(): void
    {
        $key = 'idem-' . uniqid();
        $tx1 = $this->ledger->credit(
            $this->wallet->id,
            '1',
            TransactionType::Deposit,
            $key
        );
        $tx2 = $this->ledger->credit(
            $this->wallet->id,
            '1',
            TransactionType::Deposit,
            $key
        );

        $this->assertSame($tx1->id, $tx2->id);
        $this->wallet->refresh();
        $this->assertSame('11.000000000000000000', (string) $this->wallet->balance);
    }

    public function test_transfer_moves_funds_between_wallets(): void
    {
        $wallet2 = CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'ETH',
            'balance' => '0',
            'locked_balance' => '0',
        ]);

        [$debit, $credit] = $this->ledger->transfer(
            $this->wallet->id,
            $wallet2->id,
            '3',
            'transfer-1'
        );

        $this->wallet->refresh();
        $wallet2->refresh();
        $this->assertSame('7.000000000000000000', (string) $this->wallet->balance);
        $this->assertSame('3.000000000000000000', (string) $wallet2->balance);
        $this->assertSame(TransactionType::Payment, $debit->type);
        $this->assertSame(TransactionType::Payment, $credit->type);
    }

    public function test_transfer_idempotency(): void
    {
        $wallet2 = CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'USDT',
            'balance' => '0',
            'locked_balance' => '0',
        ]);

        $key = 'transfer-idem-' . uniqid();
        $this->ledger->transfer($this->wallet->id, $wallet2->id, '2', $key);
        [$d2, $c2] = $this->ledger->transfer($this->wallet->id, $wallet2->id, '2', $key);

        $this->wallet->refresh();
        $wallet2->refresh();
        $this->assertSame('8.000000000000000000', (string) $this->wallet->balance);
        $this->assertSame('2.000000000000000000', (string) $wallet2->balance);
    }

    public function test_credit_rejects_zero_or_negative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->ledger->credit($this->wallet->id, '0', TransactionType::Deposit);
    }

    public function test_debit_rejects_zero_or_negative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->ledger->debit($this->wallet->id, '-1', TransactionType::Withdrawal);
    }
}
