<?php

namespace App\Filament\Resources\Campaigns;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Support\Translatable;
use App\Jobs\SendCampaign;
use App\Models\Campaign;
use App\Models\Zone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Push / SMS / WhatsApp campaigns to customers, kitchens or drivers. */
class CampaignResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'content';

    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Translatable::make('title', 'Title', maxLength: 65),
            Translatable::make('body', 'Message', 'textarea'),
            Select::make('audience')->options(['customers' => 'Customers', 'kitchens' => 'Kitchens', 'drivers' => 'Drivers', 'all' => 'Everyone'])->required(),
            Select::make('filters.zone_ids')->label('Zones')->multiple()->options(fn () => Zone::pluck('slug', 'id'))->placeholder('All zones'),
            CheckboxList::make('channels')->options(['push' => 'Push', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'])->default(['push'])->required()->columns(3),
            TextInput::make('deep_link')->placeholder('menbaytak://kitchen/um-alis-kitchen'),
            DateTimePicker::make('scheduled_at')->label('Send at (optional)')->after('now'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->weight('semibold')->description(fn (Campaign $r) => str($r->body)->limit(80)),
                TextColumn::make('audience')->badge(),
                TextColumn::make('channels')->badge()->color('gray'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'sent' => 'success', 'sending', 'scheduled' => 'warning', default => 'gray',
                }),
                TextColumn::make('recipients_count')->label('Recipients'),
                TextColumn::make('scheduled_at')->dateTime()->placeholder('—'),
                TextColumn::make('sent_at')->dateTime()->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Campaign $r) => $r->status === 'draft'),
                Action::make('send')
                    ->label(fn (Campaign $r) => $r->scheduled_at ? 'Schedule' : 'Send now')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->visible(fn (Campaign $r) => $r->status === 'draft')
                    ->requiresConfirmation()
                    ->action(function (Campaign $r) {
                        $r->update(['status' => $r->scheduled_at ? 'scheduled' : 'sending']);
                        SendCampaign::dispatch($r->id)->delay($r->scheduled_at ?? now());
                        Notification::make()->title('Campaign queued')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }
}
