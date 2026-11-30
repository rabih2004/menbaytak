<?php

namespace App\Filament\Resources\Tickets;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\Ticket;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** In-app support tickets tied to orders, with the status log and GPS trail attached. */
class TicketResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'support';

    protected static ?string $model = Ticket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationBadge(): ?string
    {
        $n = Ticket::where('status', TicketStatus::Open)->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return Ticket::where('status', TicketStatus::Open)->where('priority', TicketPriority::Urgent)->exists() ? 'danger' : 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make(fn (Ticket $r) => $r->subject)
                ->columnSpan(2)
                ->schema([
                    RepeatableEntry::make('messages')
                        ->hiddenLabel()
                        ->schema([
                            TextEntry::make('user.name')->hiddenLabel()->weight('semibold')
                                ->badge(fn ($record) => $record->is_internal)
                                ->color(fn ($record) => $record->is_internal ? 'warning' : ($record->user->is_staff ? 'primary' : 'gray'))
                                ->suffix(fn ($record) => $record->is_internal ? ' · internal note' : ''),
                            TextEntry::make('body')->hiddenLabel()->prose(),
                            TextEntry::make('created_at')->hiddenLabel()->since()->color('gray')->size('xs'),
                        ]),
                ]),
            Section::make('Ticket')->columnSpan(1)->schema([
                TextEntry::make('number')->fontFamily('mono'),
                TextEntry::make('status')->badge(),
                TextEntry::make('priority')->badge(),
                TextEntry::make('category')->badge(),
                TextEntry::make('openedBy.name')->label('Opened by')->helperText(fn (Ticket $r) => $r->opened_by_role),
                TextEntry::make('openedBy.phone')->label('Phone')->copyable(),
                TextEntry::make('order.number')->label('Order')->placeholder('—')
                    ->url(fn (Ticket $r) => $r->order_id ? route('filament.admin.resources.orders.view', $r->order_id) : null),
                TextEntry::make('assignedTo.name')->label('Assigned to')->placeholder('Unassigned'),
                TextEntry::make('resolution')->badge()->placeholder('—'),
                TextEntry::make('resolution_note')->placeholder('—'),
                TextEntry::make('context.gps_points')->label('GPS points on file')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['openedBy', 'order', 'assignedTo']))
            ->defaultSort('created_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('number')->fontFamily('mono')->searchable(),
                TextColumn::make('subject')->searchable()->limit(50)->weight('semibold'),
                TextColumn::make('category')->badge(),
                TextColumn::make('priority')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('openedBy.name')->label('From')->description(fn (Ticket $r) => $r->opened_by_role),
                TextColumn::make('order.number')->label('Order')->fontFamily('mono')->placeholder('—'),
                TextColumn::make('assignedTo.name')->label('Agent')->placeholder('—'),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(TicketStatus::class)->multiple()->default(['open', 'pending']),
                SelectFilter::make('category')->options(TicketCategory::class),
                SelectFilter::make('priority')->options(TicketPriority::class),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
