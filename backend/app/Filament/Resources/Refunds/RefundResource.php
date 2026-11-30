<?php

namespace App\Filament\Resources\Refunds;

use App\Enums\RefundStatus;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Refunds\Pages\ListRefunds;
use App\Models\Refund;
use App\Services\Orders\RefundService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class RefundResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'refunds';

    protected static ?string $model = Refund::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $n = Refund::where('status', RefundStatus::Pending)->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['order', 'requestedBy', 'approvedBy']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('order.number')->label('Order')->fontFamily('mono')
                    ->url(fn (Refund $r) => route('filament.admin.resources.orders.view', $r->order_id)),
                TextColumn::make('amount')->money('USD')->weight('bold'),
                TextColumn::make('status')->badge(),
                TextColumn::make('funded_by')->badge()->color('gray'),
                TextColumn::make('destination')->badge()->color('gray'),
                TextColumn::make('reason')->wrap()->limit(60),
                TextColumn::make('requestedBy.name')->label('Requested by')->placeholder('System'),
                TextColumn::make('approvedBy.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('created_at')->dateTime('d M H:i'),
            ])
            ->filters([SelectFilter::make('status')->options(RefundStatus::class)])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (Refund $r) => $r->status === RefundStatus::Pending)
                    ->requiresConfirmation()
                    ->modalDescription('Money goes to the customer wallet instantly.')
                    ->action(function (Refund $r, RefundService $service) {
                        $service->approve($r, auth()->user());
                        Notification::make()->title('Refund processed')->success()->send();
                    }),
                Action::make('reject')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (Refund $r) => $r->status === RefundStatus::Pending)
                    ->requiresConfirmation()
                    ->action(fn (Refund $r) => $r->update(['status' => RefundStatus::Rejected, 'approved_by_id' => auth()->id()])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListRefunds::route('/')];
    }
}
