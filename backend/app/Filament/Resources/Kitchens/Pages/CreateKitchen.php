<?php

namespace App\Filament\Resources\Kitchens\Pages;

use App\Filament\Resources\Kitchens\KitchenResource;
use App\Filament\Support\MapPin;
use App\Filament\Support\Translatable;
use App\Models\Cuisine;
use App\Services\Onboarding\AdminOnboarding;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff sign up a home cook on their behalf. The cook later signs in to the Kitchen app or the
 * dashboard with this phone number and finds the store ready to add dishes.
 */
class CreateKitchen extends CreateRecord
{
    protected static string $resource = KitchenResource::class;

    protected static bool $canCreateAnother = true;

    public static function canApprove(): bool
    {
        return (bool) (auth()->user()?->hasRole('super_admin') || auth()->user()?->can('kitchen_approval'));
    }

    public function form(Schema $schema): Schema
    {
        $kyc = fn (string $name, string $label, bool $multiple = false) => FileUpload::make("documents.{$name}")
            ->label($label)
            ->disk(config('menbaytak.kyc.disk'))
            ->directory('kitchens/admin')
            ->visibility('private')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            ->maxSize(8192)
            ->multiple($multiple);

        return $schema->columns(2)->components([
            Section::make('Cook')->columnSpanFull()->columns(2)
                ->description('The cook signs in later with this phone number. An existing customer account with the same number is linked.')
                ->schema([
                    TextInput::make('owner_phone')->label('Mobile number')->tel()->required()
                        ->placeholder('+96170123456')->regex('/^\+[1-9]\d{7,14}$/')
                        ->helperText('International format, e.g. +96170123456'),
                    TextInput::make('owner_name')->label('Cook name')->required()->maxLength(100),
                ]),
            Section::make('Store')->columnSpanFull()->columns(2)->schema([
                Translatable::make('name', 'Kitchen name', maxLength: 100),
                Translatable::make('story', 'Story', 'textarea', required: false),
                FileUpload::make('logo')->image()->disk('public')->directory('kitchens')->avatar(),
                FileUpload::make('cover')->image()->disk('public')->directory('kitchens'),
                TextInput::make('whatsapp')->tel(),
                Select::make('cuisines')->options(fn () => Cuisine::where('is_active', true)->get()->mapWithKeys(fn ($c) => [$c->id => $c->name]))->multiple(),
            ]),
            Section::make('Location')->columnSpanFull()->columns(2)->schema([
                TextInput::make('area')->required()->placeholder('Mar Mikhael'),
                TextInput::make('address')->placeholder('Building, floor, landmark'),
                MapPin::make(),
                Select::make('zone_id')->relationship('zone', 'slug')->label('Zone')->placeholder('Detect from the pin'),
            ]),
            Section::make('Delivery')->columnSpanFull()->columns(3)->schema([
                Toggle::make('offers_platform_delivery')->default(true),
                Toggle::make('offers_own_delivery'),
                Toggle::make('offers_pickup')->default(true),
                TextInput::make('delivery_radius_km')->numeric()->default(5)->suffix('km')->required(),
                TextInput::make('min_order')->numeric()->default(0)->prefix('$'),
                TextInput::make('default_prep_minutes')->numeric()->default(45)->minValue(5)->suffix('min')->required(),
            ]),
            Section::make('Verification documents')->columnSpanFull()->columns(2)
                ->description('Optional now; they can also be uploaded later from the Kitchen app. Files are stored privately.')
                ->schema([
                    $kyc('national_id_front', 'National ID (front) or passport'),
                    $kyc('national_id_back', 'National ID (back)'),
                    $kyc('selfie', 'Selfie'),
                    $kyc('kitchen_photo', 'Kitchen photos', multiple: true),
                    $kyc('health_certificate', 'Health certificate'),
                    $kyc('pledge', 'Signed food-safety pledge'),
                ]),
            Section::make('Review')->columnSpanFull()
                ->visible(fn () => static::canApprove())
                ->schema([
                    Toggle::make('approve_now')
                        ->label('Approve now (documents checked in person)')
                        ->helperText('Off: the kitchen joins the approval queue. On: it goes live with the Verified badge as soon as it has dishes.'),
                ]),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $approve = static::canApprove() && ($data['approve_now'] ?? false);
        unset($data['approve_now']);

        foreach (['name', 'story'] as $field) {
            $data[$field] = array_filter($data[$field] ?? [], fn ($v) => filled($v)) ?: null;
        }

        $data['documents'] = array_filter($data['documents'] ?? []);

        return app(AdminOnboarding::class)->createKitchen(array_filter($data, fn ($v) => $v !== null), auth()->user(), $approve);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
