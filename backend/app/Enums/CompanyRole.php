<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** What a person may do inside a business account. */
enum CompanyRole: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Owner = 'owner';   // everything, incl. branches and members
    case Buyer = 'buyer';   // places orders, sees invoices
    case Viewer = 'viewer'; // read-only: orders, invoices, statement

    public function canOrder(): bool
    {
        return $this !== self::Viewer;
    }

    public function canManage(): bool
    {
        return $this === self::Owner;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Owner => 'primary',
            self::Buyer => 'info',
            self::Viewer => 'gray',
        };
    }
}
