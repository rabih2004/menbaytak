<?php

namespace App\Filament\Resources\Tickets\Pages;

use App\Enums\TicketStatus;
use App\Enums\WalletType;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Services\Ledger\Ledger;
use App\Services\Ledger\LedgerLine;
use App\Services\Orders\RefundService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->schema([
                    Textarea::make('body')->label('Message')->required()->rows(4),
                    Toggle::make('is_internal')->label('Internal note (not visible to the user)'),
                ])
                ->action(function (Ticket $record, array $data) {
                    $record->messages()->create(['user_id' => auth()->id()] + $data);
                    $record->update([
                        'status' => $data['is_internal'] ? $record->status : TicketStatus::Pending,
                        'assigned_to_id' => $record->assigned_to_id ?? auth()->id(),
                    ]);
                    $this->refreshFormData(['messages']);
                }),

            Action::make('assignToMe')
                ->label('Assign to me')
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('gray')
                ->visible(fn (Ticket $record) => $record->assigned_to_id !== auth()->id())
                ->action(fn (Ticket $record) => $record->update(['assigned_to_id' => auth()->id()])),

            Action::make('resolve')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Ticket $record) => ! in_array($record->status, [TicketStatus::Resolved, TicketStatus::Closed], true))
                ->schema(fn (Ticket $record) => [
                    Select::make('resolution')->required()->live()->options([
                        'refund' => 'Refund the order',
                        'credit' => 'Wallet credit (goodwill)',
                        'penalty' => 'Penalty for kitchen / driver',
                        'no_action' => 'No action needed',
                    ]),
                    TextInput::make('amount')->numeric()->prefix('$')
                        ->visible(fn (Get $get) => in_array($get('resolution'), ['refund', 'credit'], true))
                        ->required(fn (Get $get) => in_array($get('resolution'), ['refund', 'credit'], true))
                        ->maxValue(fn () => $record->order ? (float) $record->order->total : 100),
                    Select::make('funded_by')->options(['platform' => 'Platform', 'kitchen' => 'Kitchen', 'driver' => 'Driver'])->default('platform')
                        ->visible(fn (Get $get) => $get('resolution') === 'refund'),
                    Textarea::make('resolution_note')->required(),
                ])
                ->action(function (Ticket $record, array $data, RefundService $refunds, Ledger $ledger) {
                    if ($data['resolution'] === 'refund' && $record->order) {
                        $refund = $refunds->request($record->order, (float) $data['amount'], $data['resolution_note'], auth()->user(), $data['funded_by'] ?? 'platform', $record->id);
                        $refunds->approve($refund, auth()->user());
                    }

                    if ($data['resolution'] === 'credit') {
                        $ledger->post('adjustment', $record, [
                            LedgerLine::make($ledger->platform(WalletType::PlatformPromotions), -(float) $data['amount'], 'Goodwill credit'),
                            LedgerLine::make($ledger->wallet($record->openedBy, WalletType::CustomerCredit), (float) $data['amount'], "Ticket {$record->number}"),
                        ], "Goodwill credit · ticket {$record->number}");
                    }

                    $record->update([
                        'status' => TicketStatus::Resolved,
                        'resolution' => $data['resolution'],
                        'resolution_note' => $data['resolution_note'],
                        'resolved_at' => now(),
                        'assigned_to_id' => $record->assigned_to_id ?? auth()->id(),
                    ]);

                    Notification::make()->title('Ticket resolved')->success()->send();
                }),
        ];
    }
}
