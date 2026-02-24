<?php

namespace App\Enums;

enum BlockchainDepositStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
}
