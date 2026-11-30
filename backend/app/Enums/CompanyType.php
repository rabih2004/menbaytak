<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

enum CompanyType: string implements HasLabel
{
    use EnumHelpers;

    case Supermarket = 'supermarket';
    case Restaurant = 'restaurant';
    case CloudKitchen = 'cloud_kitchen';
    case Other = 'other';
}
