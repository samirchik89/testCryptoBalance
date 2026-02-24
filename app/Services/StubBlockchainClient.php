<?php

namespace App\Services;

use App\Contracts\BlockchainClientInterface;

/**
 * Stub implementation for testing. Replace with real blockchain API client.
 */
class StubBlockchainClient implements BlockchainClientInterface
{
    public function send(string $currency, string $amount, string $toAddress): ?array
    {
        return [
            'tx_hash' => '0x' . bin2hex(random_bytes(32)),
        ];
    }

    public function getConfirmations(string $txHash): int
    {
        return 6;
    }
}
