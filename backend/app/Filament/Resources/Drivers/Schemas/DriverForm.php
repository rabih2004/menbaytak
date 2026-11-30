<?php

namespace App\Filament\Resources\Drivers\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Operational settings only. Verification decisions go through the review actions. */
class DriverForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Operations')->columns(2)->schema([
                Select::make('zone_id')->relationship('zone', 'slug')->label('Home zone'),
                TextInput::make('cash_limit')->numeric()->prefix('$')->placeholder('Zone default')
                    ->helperText('Above this cash balance, new cash orders stop until the driver settles.'),
                Toggle::make('can_pay_kitchen_at_pickup')->helperText('Driver may pay the kitchen at pickup for small cash orders.'),
                Toggle::make('is_online')->helperText('Force a driver offline.'),
                DatePicker::make('id_expires_at')->label('ID expiry'),
                DatePicker::make('licence_expires_at')->label('Licence expiry'),
            ]),
        ]);
    }
}
