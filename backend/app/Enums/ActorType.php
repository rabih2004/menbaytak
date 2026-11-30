<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ActorType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Customer = 'customer';
    case Kitchen = 'kitchen';
    case Driver = 'driver';
    case Admin = 'admin';
    case System = 'system';

    public function getColor(): string
    {
        return match ($this) {
            self::Customer => 'primary',
            self::Kitchen => 'warning',
            self::Driver => 'info',
            self::Admin => 'danger',
            self::System => 'gray',
        };
    }
}
