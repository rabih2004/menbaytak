<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/** Delivery locations of the business. */
class BranchesRelationManager extends RelationManager
{
    protected static string $relationship = 'branches';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->required()->maxLength(100),
            TextInput::make('contact_name')->maxLength(100),
            TextInput::make('contact_phone')->tel()->maxLength(30),
            TextInput::make('area')->maxLength(100),
            TextInput::make('street')->maxLength(150),
            TextInput::make('building')->maxLength(100),
            TextInput::make('floor')->maxLength(20),
            TextInput::make('lat')->numeric()->required()->minValue(-90)->maxValue(90),
            TextInput::make('lng')->numeric()->required()->minValue(-180)->maxValue(180),
            Textarea::make('directions')->rows(2)->columnSpan(2),
            Toggle::make('is_active')->label('Open for orders')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('area'),
                TextColumn::make('contact_name')->description(fn ($record) => $record->contact_phone),
                TextColumn::make('orders_count')->counts('orders')->label('Orders'),
                ToggleColumn::make('is_active')->label('Open'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make()]);
    }
}
