<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Cash = 'cash';
    case Whish = 'whish';
    case Card = 'card';
    case Wallet = 'wallet';
    case Omt = 'omt';
    case BankTransfer = 'bank_transfer';
    case Manual = 'manual';
    case Credit = 'credit'; // B2B: on account, invoiced on delivery

    public function getColor(): string
    {
        return match ($this) {
            self::Cash => 'success',
            self::Whish => 'danger',
            self::Card => 'info',
            self::Wallet => 'primary',
            self::Omt => 'warning',
            self::BankTransfer => 'gray',
            self::Manual => 'gray',
            self::Credit => 'warning',
        };
    }
}
