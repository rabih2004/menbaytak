<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Filament\Resources\Drivers\DriverActions;
use App\Filament\Resources\Drivers\DriverResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewDriver extends ViewRecord
{
    protected static string $resource = DriverResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->user->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            DriverActions::approve(),
            DriverActions::reject(),
            DriverActions::settleCash(),
            ActionGroup::make([
                DriverActions::suspend(),
                DriverActions::reinstate(),
                EditAction::make(),
            ])->button()->label('More'),
        ];
    }
}
