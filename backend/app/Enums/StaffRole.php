<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StaffRole: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case SuperAdmin = 'super_admin';
    case Operations = 'operations';
    case Support = 'support';
    case Finance = 'finance';
    case Content = 'content';
    case KycReviewer = 'kyc_reviewer';

    public function getColor(): string
    {
        return match ($this) {
            self::SuperAdmin => 'danger',
            self::Operations => 'warning',
            self::Support => 'info',
            self::Finance => 'success',
            self::Content => 'primary',
            self::KycReviewer => 'gray',
        };
    }
}
