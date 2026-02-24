<?php

namespace App\Models;

use App\Enums\BlockchainDepositStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockchainDeposit extends Model
{
    protected $fillable = [
        'wallet_id',
        'tx_hash',
        'amount',
        'confirmations',
        'required_confirmations',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:18',
            'status' => BlockchainDepositStatus::class,
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CryptoWallet::class, 'wallet_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', BlockchainDepositStatus::Pending);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmations >= $this->required_confirmations;
    }
}
