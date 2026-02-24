<?php

namespace App\Contracts;

interface BlockchainClientInterface
{
    /**
     * Send crypto to an address.
     *
     * @return array{tx_hash: string}|null Returns tx_hash on success, null on failure
     */
    public function send(string $currency, string $amount, string $toAddress): ?array;

    /**
     * Get current confirmation count for a transaction.
     */
    public function getConfirmations(string $txHash): int;
}
