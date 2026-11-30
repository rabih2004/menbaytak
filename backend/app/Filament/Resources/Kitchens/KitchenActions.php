<?php

namespace App\Filament\Resources\Kitchens;

use App\Enums\KitchenStatus;
use App\Models\Badge;
use App\Models\Kitchen;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Approval workflow actions shared by the kitchen table and view page. */
final class KitchenActions
{
    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Kitchen $record) => in_array($record->status, [KitchenStatus::Pending, KitchenStatus::Rejected], true))
            ->authorize(fn () => auth()->user()->can('kitchen_approval') || auth()->user()->hasRole('super_admin'))
            ->requiresConfirmation()
            ->modalDescription('The kitchen goes live and gets the Verified badge.')
            ->action(function (Kitchen $record) {
                $record->update([
                    'status' => KitchenStatus::Approved,
                    'approved_at' => now(),
                    'approved_by_id' => auth()->id(),
                    'status_reason' => null,
                ]);
                $record->documents()->where('status', 'pending')->update(['status' => 'approved', 'reviewed_by_id' => auth()->id(), 'reviewed_at' => now()]);
                $record->grantBadge(Badge::VERIFIED, auth()->id());

                Notification::make()->title('Kitchen approved')->success()->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Kitchen $record) => $record->status === KitchenStatus::Pending)
            ->authorize(fn () => auth()->user()->can('kitchen_approval') || auth()->user()->hasRole('super_admin'))
            ->schema([
                Textarea::make('reason')->label('Reason shown to the cook')->required()->maxLength(255),
            ])
            ->action(function (Kitchen $record, array $data) {
                $record->update(['status' => KitchenStatus::Rejected, 'status_reason' => $data['reason']]);
                Notification::make()->title('Kitchen rejected')->warning()->send();
            });
    }

    public static function suspend(): Action
    {
        return Action::make('suspend')
            ->label('Suspend')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Kitchen $record) => $record->status === KitchenStatus::Approved)
            ->schema([
                Textarea::make('reason')->required()->maxLength(255),
            ])
            ->action(function (Kitchen $record, array $data) {
                $record->update(['status' => KitchenStatus::Suspended, 'status_reason' => $data['reason']]);
                Notification::make()->title('Kitchen suspended')->warning()->send();
            });
    }

    public static function reinstate(): Action
    {
        return Action::make('reinstate')
            ->label('Reinstate')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('success')
            ->visible(fn (Kitchen $record) => $record->status === KitchenStatus::Suspended)
            ->requiresConfirmation()
            ->action(fn (Kitchen $record) => $record->update(['status' => KitchenStatus::Approved, 'status_reason' => null]));
    }

    /** Lifts the automatic pause set by a food-safety report, after review. */
    public static function liftSafetyPause(): Action
    {
        return Action::make('liftSafetyPause')
            ->label('Lift safety pause')
            ->icon(Heroicon::OutlinedShieldCheck)
            ->color('warning')
            ->visible(fn (Kitchen $record) => $record->is_paused && $record->pause_reason === 'food_safety_review')
            ->requiresConfirmation()
            ->modalDescription('Only after the food-safety report has been reviewed and resolved.')
            ->action(fn (Kitchen $record) => $record->update(['is_paused' => false, 'pause_reason' => null, 'paused_until' => null]));
    }

    public static function markInspected(): Action
    {
        return Action::make('markInspected')
            ->label('Mark kitchen inspected')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('info')
            ->visible(fn (Kitchen $record) => ! $record->hasBadge(Badge::KITCHEN_INSPECTED))
            ->requiresConfirmation()
            ->modalDescription('Confirms our team checked the kitchen (photos or a visit).')
            ->action(function (Kitchen $record) {
                $record->update(['inspected_at' => now()]);
                $record->grantBadge(Badge::KITCHEN_INSPECTED, auth()->id());
            });
    }

    public static function feature(): Action
    {
        return Action::make('feature')
            ->label(fn (Kitchen $record) => $record->is_featured ? 'Stop featuring' : 'Feature on home')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('primary')
            ->schema(fn (Kitchen $record) => $record->is_featured ? [] : [
                DateTimePicker::make('featured_until')->label('Featured until (optional)')->after('now'),
            ])
            ->action(fn (Kitchen $record, array $data) => $record->update([
                'is_featured' => ! $record->is_featured,
                'featured_until' => $record->is_featured ? null : ($data['featured_until'] ?? null),
            ]));
    }
}
