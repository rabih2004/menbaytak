<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WalletType: string implements HasColor, HasLabel
{
    use EnumHelpers;

    case CustomerCredit = 'customer_credit';
    case KitchenEarnings = 'kitchen_earnings';
    case DriverEarnings = 'driver_earnings';
    case DriverCash = 'driver_cash';
    case PlatformRevenue = 'platform_revenue';
    case PlatformClearing = 'platform_clearing';
    case PlatformPromotions = 'platform_promotions';
    case GatewayWhish = 'gateway_whish';
    case GatewayCard = 'gateway_card';
    case GatewayBank = 'gateway_bank';
    case CompanyReceivable = 'company_receivable'; // negative = the business owes the platform
    case TaxPayable = 'tax_payable';

    public function getColor(): string
    {
        return match ($this) {
            self::CustomerCredit => 'primary',
            self::KitchenEarnings => 'success',
            self::DriverEarnings => 'success',
            self::DriverCash => 'warning',
            self::PlatformRevenue => 'info',
            self::PlatformClearing => 'gray',
            self::PlatformPromotions => 'danger',
            self::GatewayWhish => 'gray',
            self::GatewayCard => 'gray',
            self::GatewayBank => 'gray',
            self::CompanyReceivable => 'warning',
            self::TaxPayable => 'danger',
        };
    }
}
