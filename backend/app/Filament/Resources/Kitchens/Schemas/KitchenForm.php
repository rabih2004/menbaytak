<?php

namespace App\Filament\Resources\Kitchens\Schemas;

use App\Filament\Support\Translatable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Admin edits to a kitchen's profile and operations. Status changes go through the approval actions. */
class KitchenForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Profile')->columnSpanFull()->columns(2)->schema([
                Translatable::make('name', 'Name'),
                Translatable::make('story', 'Story', 'textarea', required: false),
                FileUpload::make('logo')->image()->disk('public')->directory('kitchens')->avatar(),
                FileUpload::make('cover')->image()->disk('public')->directory('kitchens'),
                TextInput::make('phone')->tel(),
                TextInput::make('whatsapp')->tel(),
                TextInput::make('area'),
                TextInput::make('address'),
                TextInput::make('lat')->numeric()->rules(['between:-90,90']),
                TextInput::make('lng')->numeric()->rules(['between:-180,180']),
                Select::make('zone_id')->relationship('zone', 'slug')->label('Zone'),
                Select::make('cuisines')->relationship('cuisines', 'slug')->multiple()->preload(),
            ]),
            Section::make('Operations')->columnSpanFull()->columns(3)->schema([
                TextInput::make('default_prep_minutes')->numeric()->minValue(5)->suffix('min'),
                TextInput::make('accept_timeout_seconds')->numeric()->placeholder('Platform default')->suffix('sec'),
                TextInput::make('min_order')->numeric()->prefix('$'),
                Toggle::make('offers_platform_delivery'),
                Toggle::make('offers_own_delivery'),
                Toggle::make('offers_pickup'),
                TextInput::make('own_delivery_fee')->numeric()->prefix('$'),
                TextInput::make('delivery_radius_km')->numeric()->suffix('km'),
                Toggle::make('is_paused'),
                Toggle::make('is_featured'),
                DateTimePicker::make('featured_until'),
            ]),
        ]);
    }
}
