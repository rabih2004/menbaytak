<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum KycStatus: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case NotStarted = 'not_started';
    case Pending = 'pending';
    case Passed = 'passed';
    case Failed = 'failed';
    case ManualReview = 'manual_review';

    public function getColor(): string
    {
        return match ($this) {
            self::NotStarted => 'gray',
            self::Pending => 'warning',
            self::Passed => 'success',
            self::Failed => 'danger',
            self::ManualReview => 'info',
        };
    }
}
