<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum FundedBy: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case Platform = 'platform';
    case Kitchen = 'kitchen';
    case Shared = 'shared';

    public function getColor(): string
    {
        return match ($this) {
            self::Platform => 'info',
            self::Kitchen => 'primary',
            self::Shared => 'warning',
        };
    }
}
