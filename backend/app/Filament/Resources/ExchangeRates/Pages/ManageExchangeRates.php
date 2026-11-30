<?php

namespace App\Filament\Resources\ExchangeRates\Pages;

use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageExchangeRates extends ManageRecords
{
    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Set new rate')
                ->mutateDataUsing(fn (array $data) => $data + ['base' => 'USD', 'quote' => 'LBP', 'set_by_id' => auth()->id()]),
        ];
    }
}
