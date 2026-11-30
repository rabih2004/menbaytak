<?php

namespace App\Filament\Resources\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class SubscriptionResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'plans_finance';

    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['subscriber', 'plan']))
            ->defaultSort('current_period_end')
            ->columns([
                TextColumn::make('subscriber_type')->label('Type')->badge(),
                TextColumn::make('subscriber')->label('Account')->weight('semibold')
                    ->state(fn (Subscription $r) => $r->subscriber_type === 'kitchen' ? $r->subscriber?->name : $r->subscriber?->user?->name),
                TextColumn::make('plan.name')->label('Plan'),
                TextColumn::make('status')->badge(),
                TextColumn::make('price')->money('USD'),
                TextColumn::make('trial_ends_at')->label('Trial ends')->date()->placeholder('—'),
                TextColumn::make('current_period_end')->label('Period ends')->date()->sortable()
                    ->color(fn (Subscription $r) => $r->current_period_end?->isPast() ? 'danger' : null),
                TextColumn::make('grace_ends_at')->label('Grace ends')->date()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(SubscriptionStatus::class)->multiple(),
                SelectFilter::make('subscriber_type')->label('Type')->options(['kitchen' => 'Kitchen', 'driver' => 'Driver']),
                SelectFilter::make('plan')->relationship('plan', 'slug'),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('changePlan')
                        ->icon(Heroicon::OutlinedArrowsUpDown)
                        ->schema(fn (Subscription $r) => [
                            Select::make('plan_id')->label('New plan')->required()
                                ->options(Plan::active()->where('audience', $r->subscriber_type)->get()->pluck('name', 'id')),
                        ])
                        ->action(function (Subscription $r, array $data, SubscriptionService $service) {
                            $service->changePlan($r, Plan::findOrFail($data['plan_id']));
                            Notification::make()->title('Plan changed')->success()->send();
                        }),
                    Action::make('extend')
                        ->label('Extend / grant free period')
                        ->icon(Heroicon::OutlinedGift)
                        ->schema([DatePicker::make('until')->required()->after('today')])
                        ->action(fn (Subscription $r, array $data) => $r->update([
                            'status' => SubscriptionStatus::Active,
                            'current_period_end' => now()->parse($data['until'])->endOfDay(),
                            'grace_ends_at' => null,
                        ])),
                    Action::make('issueInvoice')
                        ->label('Issue renewal invoice')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->requiresConfirmation()
                        ->action(function (Subscription $r, SubscriptionService $service) {
                            $invoice = $service->issueInvoice($r);
                            Notification::make()->title("Invoice {$invoice->number} issued")->success()->send();
                        }),
                ]),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptions::route('/')];
    }
}
