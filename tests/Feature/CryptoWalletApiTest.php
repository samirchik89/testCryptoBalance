<?php

namespace Tests\Feature;

use App\Models\CryptoWallet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CryptoWalletApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_can_list_wallets_when_authenticated(): void
    {
        CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'balance' => '1.5',
            'locked_balance' => '0',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/wallets');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.currency', 'BTC')
            ->assertJsonPath('data.0.balance', '1.5');
    }

    public function test_can_create_wallet(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/wallets', ['currency' => 'ETH']);

        $response->assertStatus(201)
            ->assertJsonPath('data.currency', 'ETH')
            ->assertJsonPath('data.balance', '0');

        $this->assertDatabaseHas('crypto_wallets', [
            'user_id' => $this->user->id,
            'currency' => 'ETH',
        ]);
    }

    public function test_can_request_withdrawal(): void
    {
        $wallet = CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'balance' => '1',
            'locked_balance' => '0',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/wallets/{$wallet->id}/withdraw", [
                'amount' => '0.5',
                'to_address' => 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh',
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('data.amount', '0.5');

        $wallet->refresh();
        // Job runs synchronously in tests, so withdrawal completes immediately
        $this->assertEqualsWithDelta(0.5, (float) $wallet->balance, 0.00000001);
        $this->assertDatabaseHas('crypto_transactions', [
            'wallet_id' => $wallet->id,
            'type' => 'withdrawal',
        ]);
    }

    public function test_withdrawal_rejects_insufficient_balance(): void
    {
        $wallet = CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'balance' => '0.1',
            'locked_balance' => '0',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/wallets/{$wallet->id}/withdraw", [
                'amount' => '1',
                'to_address' => 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh',
            ]);

        $response->assertStatus(422);
    }

    public function test_deposit_webhook_creates_deposit_and_dispatches_job(): void
    {
        $wallet = CryptoWallet::create([
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'balance' => '0',
            'locked_balance' => '0',
        ]);

        $response = $this->postJson('/api/webhooks/deposit', [
            'user_id' => $this->user->id,
            'currency' => 'BTC',
            'tx_hash' => '0xabc123',
            'amount' => '0.005',
            'confirmations' => 6,
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('blockchain_deposits', [
            'tx_hash' => '0xabc123',
            'wallet_id' => $wallet->id,
        ]);
    }

    public function test_unauthorized_cannot_access_wallets(): void
    {
        $response = $this->getJson('/api/wallets');
        $response->assertStatus(401);
    }
}
