<?php

namespace App\Filament\Resources\Kitchens\Pages;

use App\Filament\Resources\Kitchens\KitchenActions;
use App\Filament\Resources\Kitchens\KitchenResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewKitchen extends ViewRecord
{
    protected static string $resource = KitchenResource::class;

    protected function getHeaderActions(): array
    {
        return [
            KitchenActions::approve(),
            KitchenActions::reject(),
            KitchenActions::liftSafetyPause(),
            ActionGroup::make([
                KitchenActions::markInspected(),
                KitchenActions::feature(),
                KitchenActions::suspend(),
                KitchenActions::reinstate(),
                EditAction::make(),
            ])->button()->label('More'),
        ];
    }
}
