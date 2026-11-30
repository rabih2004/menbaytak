<?php

namespace App\Filament\Resources\Staff;

use App\Enums\StaffRole;
use App\Enums\UserStatus;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\EditStaff;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/** Admin staff accounts and their roles: Super admin, Operations, Support, Finance, Content, KYC reviewer. */
class StaffResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'staff';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Staff member';

    protected static ?string $pluralModelLabel = 'Staff';

    protected static ?string $slug = 'staff';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_staff', true)->with('roles');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required(),
            TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('phone')->tel()->unique(ignoreRecord: true),
            Select::make('locale')->options(['en' => 'English', 'ar' => 'العربية'])->default('en')->required(),
            TextInput::make('password')
                ->password()
                ->revealable()
                ->rule(Password::min(12)->mixedCase()->numbers())
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state))
                ->helperText('Leave empty to keep the current password.'),
            Select::make('status')->options(UserStatus::class)->default('active')->required(),
            CheckboxList::make('roles')
                ->relationship('roles', 'name', fn (Builder $query) => $query->whereIn('name', StaffRole::values()))
                ->getOptionLabelFromRecordUsing(fn ($record) => StaffRole::from($record->name)->getLabel())
                ->columns(3)
                ->required()
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('semibold'),
                TextColumn::make('email')->searchable(),
                TextColumn::make('roles.name')->label('Roles')->badge()
                    ->formatStateUsing(fn (string $state) => StaffRole::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('status')->badge(),
                TextColumn::make('last_seen_at')->since()->placeholder('—'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaff::route('/'),
            'create' => CreateStaff::route('/create'),
            'edit' => EditStaff::route('/{record}/edit'),
        ];
    }
}
