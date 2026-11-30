<?php

namespace App\Filament\Support;

use App\Enums\DocumentStatus;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * KYC documents (ID, selfie, licence...). Files open only through short-lived signed links,
 * only for the KYC reviewer role, and each opening is written to the audit log.
 */
final class KycDocumentsTable
{
    public static function canOpen(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'kyc_reviewer']);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('type')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('type')->formatStateUsing(fn (string $state) => str($state)->replace('_', ' ')->title())->weight('semibold'),
                TextColumn::make('status')->badge(),
                TextColumn::make('expires_at')->date()->placeholder('—')
                    ->color(fn (Model $r) => $r->expires_at?->isPast() ? 'danger' : null),
                TextColumn::make('review_note')->placeholder('—')->wrap(),
                TextColumn::make('reviewedBy.name')->label('Reviewed by')->placeholder('—'),
                TextColumn::make('created_at')->label('Uploaded')->since(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon(Heroicon::OutlinedEye)
                    ->visible(fn () => self::canOpen())
                    ->action(function (Model $record, Component $livewire) {
                        $url = $record->temporaryUrl();
                        $livewire->js('window.open('.json_encode($url).', "_blank", "noopener")');
                    }),
                Action::make('approveDoc')
                    ->label('Accept')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (Model $record) => self::canOpen() && $record->status !== DocumentStatus::Approved)
                    ->action(fn (Model $record) => $record->update([
                        'status' => DocumentStatus::Approved, 'reviewed_by_id' => auth()->id(), 'reviewed_at' => now(), 'review_note' => null,
                    ])),
                Action::make('rejectDoc')
                    ->label('Reject')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (Model $record) => self::canOpen() && $record->status !== DocumentStatus::Rejected)
                    ->schema([Textarea::make('review_note')->label('What should they fix?')->required()])
                    ->action(fn (Model $record, array $data) => $record->update([
                        'status' => DocumentStatus::Rejected, 'review_note' => $data['review_note'], 'reviewed_by_id' => auth()->id(), 'reviewed_at' => now(),
                    ])),
            ]);
    }
}
