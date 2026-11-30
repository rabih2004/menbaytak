<?php

namespace App\Filament\Resources\Kitchens\Schemas;

use App\Models\Kitchen;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class KitchenInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Store')
                ->columnSpan(2)
                ->columns(2)
                ->schema([
                    ImageEntry::make('cover')->disk('public')->columnSpanFull()->height(180)->hidden(fn (Kitchen $r) => ! $r->cover),
                    ImageEntry::make('logo')->disk('public')->circular()->height(72),
                    TextEntry::make('name')->size('lg')->weight('bold'),
                    TextEntry::make('story')->columnSpanFull()->placeholder('No story yet'),
                    TextEntry::make('owner.name')->label('Owner'),
                    TextEntry::make('owner.phone')->label('Owner phone')->copyable(),
                    TextEntry::make('whatsapp')->placeholder('—'),
                    TextEntry::make('area')->placeholder('—'),
                    TextEntry::make('address')->columnSpanFull()->placeholder('—'),
                    TextEntry::make('location')
                        ->state(fn (Kitchen $r) => $r->lat ? "{$r->lat}, {$r->lng}" : null)
                        ->url(fn (Kitchen $r) => $r->lat ? "https://maps.google.com/?q={$r->lat},{$r->lng}" : null, true)
                        ->placeholder('No map pin'),
                    TextEntry::make('zone.name')->label('Zone')->badge()->placeholder('Outside all zones'),
                ]),

            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Status')->schema([
                    TextEntry::make('status')->badge(),
                    TextEntry::make('status_reason')->placeholder('—')->color('danger'),
                    TextEntry::make('submitted_at')->dateTime()->placeholder('Not submitted'),
                    TextEntry::make('approved_at')->dateTime()->placeholder('—'),
                    IconEntry::make('is_paused')->label('Paused')->boolean(),
                    TextEntry::make('pause_reason')->placeholder('—'),
                ]),
                Section::make('Subscription')->schema([
                    TextEntry::make('subscription.plan.name')->label('Plan')->placeholder('None'),
                    TextEntry::make('subscription.status')->label('Status')->badge(),
                    TextEntry::make('subscription.trial_ends_at')->label('Trial ends')->dateTime()->placeholder('—'),
                    TextEntry::make('subscription.current_period_end')->label('Renews / lapses')->dateTime()->placeholder('—'),
                ]),
                Section::make('Performance')->columns(2)->schema([
                    TextEntry::make('rating_avg')->label('Rating')->formatStateUsing(fn ($state, Kitchen $r) => $r->rating_count ? number_format($state, 2).' ★' : 'New'),
                    TextEntry::make('rating_count')->label('Ratings'),
                    TextEntry::make('orders_count')->label('Delivered orders'),
                    TextEntry::make('default_prep_minutes')->label('Prep (min)'),
                ]),
            ]),

            Section::make('Delivery & operations')->columnSpan(2)->columns(3)->schema([
                IconEntry::make('offers_platform_delivery')->label('Platform drivers')->boolean(),
                IconEntry::make('offers_own_delivery')->label('Own delivery')->boolean(),
                IconEntry::make('offers_pickup')->label('Pickup')->boolean(),
                TextEntry::make('delivery_radius_km')->suffix(' km'),
                TextEntry::make('min_order')->money('USD'),
                TextEntry::make('order_cutoff_time')->placeholder('—'),
                TextEntry::make('hours')
                    ->label('Working hours')
                    ->columnSpanFull()
                    ->state(fn (Kitchen $r) => $r->hours->map(fn ($h) => now()->startOfWeek(0)->addDays($h->day_of_week)->translatedFormat('D').': '.($h->is_closed ? '—' : substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5)))->implode(' · ')),
            ]),

            Section::make('Trust & food safety')->columnSpan(1)->schema([
                TextEntry::make('badges.name')->label('Badges')->badge()->placeholder('None'),
                TextEntry::make('food_safety_pledge_at')->label('Pledge signed')->dateTime()->placeholder('Not signed'),
                TextEntry::make('inspected_at')->label('Inspected')->dateTime()->placeholder('Not inspected'),
                KeyValueEntry::make('hygiene_checklist')->label('Hygiene checklist')
                    ->state(fn (Kitchen $r) => collect($r->hygiene_checklist ?? [])->map(fn ($v) => $v ? '✓' : '✗')->all()),
            ]),
        ]);
    }
}
