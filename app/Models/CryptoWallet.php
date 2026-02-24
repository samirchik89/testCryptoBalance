<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CryptoWallet extends Model
{
    protected $fillable = [
        'user_id',
        'currency',
        'balance',
        'locked_balance',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:18',
            'locked_balance' => 'decimal:18',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CryptoTransaction::class, 'wallet_id');
    }

    public function blockchainDeposits(): HasMany
    {
        return $this->hasMany(BlockchainDeposit::class, 'wallet_id');
    }

    /**
     * Get available balance (balance minus locked).
     */
    public function getAvailableBalanceAttribute(): string
    {
        return (string) (\bcsub((string) $this->balance, (string) $this->locked_balance, 18));
    }
}
