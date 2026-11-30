<?php

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSettings extends ManageRecords
{
    protected static string $resource = SettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Override a rule')
                ->mutateDataUsing(function (array $data) {
                    [$group, $key] = explode('.', $data['full_key'], 2);

                    return ['group' => $group, 'key' => $key, 'value' => SettingResource::castValue($data['value'])];
                }),
        ];
    }
}
