<?php

namespace App\Filament\Resources\Orders;

use App\Enums\ActorType;
use App\Enums\OrderStatus;
use App\Models\Driver;
use App\Models\Order;
use App\Services\Dispatch\DispatchService;
use App\Services\Orders\OrderService;
use App\Services\Orders\RefundService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/** Live operations: manual driver assignment, cancel and refund any order. */
final class OrderActions
{
    public static function assignDriver(): Action
    {
        return Action::make('assignDriver')
            ->label(fn (Order $r) => $r->delivery?->driver_id ? 'Reassign driver' : 'Assign driver')
            ->icon(Heroicon::OutlinedTruck)
            ->color('warning')
            ->visible(fn (Order $r) => $r->usesPlatformDriver()
                && in_array($r->status, [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Failed], true))
            ->schema(fn (Order $r) => [
                Select::make('driver_id')
                    ->label('Online drivers (nearest first)')
                    ->required()
                    ->searchable()
                    ->options(fn () => Driver::online()->with('user')
                        ->withDistanceFrom($r->kitchen->lat, $r->kitchen->lng)
                        ->orderBy('distance_km')
                        ->limit(30)
                        ->get()
                        ->mapWithKeys(fn (Driver $d) => [$d->id => "{$d->user->name} · {$d->distance_km} km · {$d->active_jobs} active · cash \${$d->cash_in_hand}"])),
            ])
            ->action(function (Order $r, array $data) {
                app(DispatchService::class)->assignManually($r->delivery, Driver::findOrFail($data['driver_id']), auth()->user());
                Notification::make()->title('Driver assigned')->success()->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelOrder')
            ->label('Cancel order')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Order $r) => ! $r->status->isFinal())
            ->schema([Textarea::make('reason')->required()->maxLength(255)])
            ->requiresConfirmation()
            ->modalDescription('Prepaid amounts are refunded to the customer wallet automatically.')
            ->action(function (Order $r, array $data) {
                try {
                    app(OrderService::class)->cancel($r, ActorType::Admin, $data['reason'], auth()->user());

                    Notification::make()->title('Order cancelled')->success()->send();
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                }
            });
    }

    public static function refund(): Action
    {
        return Action::make('refund')
            ->label('Refund')
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('gray')
            ->visible(fn (Order $r) => in_array($r->status, [OrderStatus::Delivered, OrderStatus::Failed, OrderStatus::Cancelled], true)
                && (auth()->user()->can('refunds') || auth()->user()->hasRole('super_admin')))
            ->schema(fn (Order $r) => [
                TextInput::make('amount')->numeric()->prefix('$')->required()->minValue(0.01)->maxValue((float) $r->total)->default((float) $r->total),
                Select::make('funded_by')->options(['platform' => 'Platform', 'kitchen' => 'Kitchen', 'driver' => 'Driver'])->default('platform')->required(),
                Textarea::make('reason')->required(),
            ])
            ->action(function (Order $r, array $data) {
                try {
                    $service = app(RefundService::class);
                    $refund = $service->request($r, (float) $data['amount'], $data['reason'], auth()->user(), $data['funded_by']);
                    $service->approve($refund, auth()->user());

                    Notification::make()->title('Refunded to customer wallet')->success()->send();
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                }
            });
    }
}
