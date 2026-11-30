<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Models\Invoice;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Order invoices of the business. Payments are recorded with "Record payment" on the account. */
class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->where('type', 'order')->with('order'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->fontFamily('mono')->weight('bold'),
                TextColumn::make('order.number')->label('Order')->fontFamily('mono'),
                TextColumn::make('order.po_number')->label('PO')->placeholder('—'),
                TextColumn::make('total')->money('USD'),
                TextColumn::make('tax')->money('USD'),
                TextColumn::make('amount_paid')->label('Paid')->money('USD'),
                TextColumn::make('balance')->label('Balance')->money('USD')->state(fn (Invoice $r) => $r->balanceDue()),
                TextColumn::make('status')->badge()
                    ->state(fn (Invoice $r) => $r->isOverdue() ? 'overdue' : $r->status)
                    ->color(fn (string $state) => match ($state) {
                        'paid' => 'success', 'overdue' => 'danger', 'open' => 'warning', default => 'gray',
                    }),
                TextColumn::make('due_at')->date(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['open' => 'Open', 'paid' => 'Paid', 'void' => 'Void']),
            ]);
    }
}
