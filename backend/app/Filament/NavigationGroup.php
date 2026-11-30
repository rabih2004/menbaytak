<?php

namespace App\Filament;

use Filament\Support\Contracts\HasLabel;

/** Admin sidebar groups, in display order. */
enum NavigationGroup: string implements HasLabel
{
    case Operations = 'operations';
    case Kitchens = 'kitchens';
    case Drivers = 'drivers';
    case Customers = 'customers';
    case Support = 'support';
    case Finance = 'finance';
    case Catalogue = 'catalogue';
    case Content = 'content';
    case Pricing = 'pricing';
    case Settings = 'settings';

    public function getLabel(): string
    {
        return __("admin.nav.{$this->value}");
    }
}
