<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/** Every admin action with before and after values, plus KYC document views. */
class AuditLogResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'settings';

    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 9;

    protected static ?string $modelLabel = 'Audit entry';

    protected static ?string $pluralModelLabel = 'Audit log';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('causer.name')->label('By')->placeholder('System / app user'),
            TextEntry::make('log_name')->label('Model')->badge(),
            TextEntry::make('event')->badge(),
            TextEntry::make('subject_id')->label('Record ID'),
            TextEntry::make('description'),
            KeyValueEntry::make('properties.old')->label('Before')->columnSpanFull(),
            KeyValueEntry::make('properties.attributes')->label('After')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('causer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime('d M Y H:i:s')->sortable(),
                TextColumn::make('causer.name')->label('By')->placeholder('System'),
                TextColumn::make('log_name')->label('Model')->badge(),
                TextColumn::make('event')->badge()->color(fn (?string $state) => match ($state) {
                    'created' => 'success', 'deleted' => 'danger', 'updated' => 'warning', default => 'gray',
                }),
                TextColumn::make('subject_id')->label('ID'),
                TextColumn::make('changes')->label('Changed fields')
                    ->state(fn (Activity $r) => implode(', ', array_keys($r->properties['attributes'] ?? [])))
                    ->limit(60)->color('gray'),
            ])
            ->filters([
                SelectFilter::make('log_name')->label('Model')->options(fn () => Activity::query()->distinct()->pluck('log_name', 'log_name')->all()),
                SelectFilter::make('event')->options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted', 'viewed' => 'Viewed']),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
