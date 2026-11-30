<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Enums\VehicleType;
use App\Filament\Resources\Drivers\DriverResource;
use App\Services\Onboarding\AdminOnboarding;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff register a driver met in person. The driver signs in to the Driver app with this phone
 * number; a live selfie is still asked the first time they go online.
 */
class CreateDriver extends CreateRecord
{
    protected static string $resource = DriverResource::class;

    protected static bool $canCreateAnother = true;

    public static function canVerify(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'kyc_reviewer']);
    }

    public function form(Schema $schema): Schema
    {
        $kyc = fn (string $name, string $label) => FileUpload::make("documents.{$name}")
            ->label($label)
            ->disk(config('menbaytak.kyc.disk'))
            ->directory('drivers/admin')
            ->visibility('private')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            ->maxSize(8192);

        // Plate and licence are needed for motor vehicles only (the state may be the enum or its value)
        $motor = function (Get $get): bool {
            $type = $get('vehicle.type');
            $type = $type instanceof VehicleType ? $type : VehicleType::tryFrom((string) $type);

            return $type !== null && $type !== VehicleType::Bicycle;
        };

        return $schema->columns(2)->components([
            Section::make('Driver')->columnSpanFull()->columns(2)
                ->description('The driver signs in to the Driver app later with this phone number.')
                ->schema([
                    TextInput::make('phone')->label('Mobile number')->tel()->required()
                        ->placeholder('+96170123456')->regex('/^\+[1-9]\d{7,14}$/')
                        ->helperText('International format, e.g. +96170123456'),
                    TextInput::make('name')->label('Full name')->required()->maxLength(100),
                    DatePicker::make('date_of_birth')->required()->maxDate(now()->subYears(18)),
                    Select::make('zone_id')->relationship('zone', 'slug')->label('Home zone'),
                ]),
            Section::make('Vehicle')->columnSpanFull()->columns(3)->schema([
                Select::make('vehicle.type')->label('Type')->options(VehicleType::class)->required()->live(),
                TextInput::make('vehicle.plate_number')->label('Plate number')->maxLength(20)->required($motor),
                TextInput::make('vehicle.make')->label('Make')->maxLength(50),
                TextInput::make('vehicle.model')->label('Model')->maxLength(50),
                TextInput::make('vehicle.color')->label('Colour')->maxLength(30),
                FileUpload::make('vehicle.photo')->label('Vehicle photo')->image()->disk('public')->directory('drivers/vehicles'),
            ]),
            Section::make('Identity')->columnSpanFull()->columns(2)
                ->description('Files are stored privately and only verification staff can open them.')
                ->schema([
                    TextInput::make('national_id_number')->label('ID or passport number')->maxLength(50)->unique('drivers', 'national_id_number'),
                    DatePicker::make('id_expires_at')->label('ID expiry')->minDate(today()),
                    $kyc('national_id_front', 'National ID (front) or passport'),
                    $kyc('national_id_back', 'National ID (back)'),
                    $kyc('selfie', 'Selfie'),
                    DatePicker::make('licence_expires_at')->label('Licence expiry')->minDate(today())->required($motor),
                    $kyc('driving_licence', 'Driving licence')->required(fn (Get $get) => $motor($get) && $get('verified_in_person')),
                    $kyc('criminal_record', 'Criminal-record certificate (optional, "Background checked" badge)'),
                ]),
            Section::make('Review')->columnSpanFull()
                ->visible(fn () => static::canVerify())
                ->schema([
                    Toggle::make('verified_in_person')
                        ->label('Approve now: ID, licence and face checked in person')
                        ->helperText('Off: the driver joins the KYC review queue. On: approved now; the driver can go online once the subscription is active.')
                        ->live(),
                ]),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $verified = static::canVerify() && ($data['verified_in_person'] ?? false);
        unset($data['verified_in_person']);

        if ($verified && empty($data['documents']['national_id_front']) && empty($data['documents']['passport'])) {
            $this->addError('data.documents.national_id_front', __('Upload the ID or passport to approve now.'));
            $this->halt();
        }

        return app(AdminOnboarding::class)->createDriver($data, auth()->user(), $verified);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
