<?php

namespace App\Filament\Resources\Drivers\Schemas;

use App\Filament\Support\KycDocumentsTable;
use App\Models\Driver;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DriverInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $doc = fn (Driver $r, string $type) => $r->documents->where('type', $type)->sortByDesc('id')->first();

        return $schema->columns(3)->components([
            // KYC review: ID and live selfie side by side, with the face-match score
            Section::make('Identity check')
                ->description('Only KYC reviewers see these images. Every view is logged.')
                ->columnSpanFull()
                ->columns(4)
                ->visible(fn () => KycDocumentsTable::canOpen())
                ->schema([
                    ImageEntry::make('id_front')->label('ID / passport')
                        ->state(fn (Driver $r) => ($d = $doc($r, 'passport') ?? $doc($r, 'national_id_front')) ? $d->temporaryUrl() : null)
                        ->height(220)->placeholder('Not uploaded'),
                    ImageEntry::make('id_back')->label('ID back')
                        ->state(fn (Driver $r) => ($d = $doc($r, 'national_id_back')) ? $d->temporaryUrl() : null)
                        ->height(220)->placeholder('—'),
                    ImageEntry::make('selfie')->label('Live selfie')
                        ->state(fn (Driver $r) => ($d = $doc($r, 'selfie')) ? $d->temporaryUrl() : null)
                        ->height(220)->placeholder('Not uploaded'),
                    Grid::make(1)->schema([
                        TextEntry::make('kyc_status')->label('KYC status')->badge(),
                        TextEntry::make('face_match')->label('Face match score')
                            ->state(fn (Driver $r) => $r->kycChecks()->latest()->value('face_match_score'))
                            ->formatStateUsing(fn ($state) => $state !== null ? "{$state}%" : 'Manual review')
                            ->color(fn ($state) => $state === null ? 'gray' : ($state >= config('menbaytak.kyc.face_match_threshold') ? 'success' : 'danger')),
                        TextEntry::make('national_id_number')->label('ID number')->placeholder('—'),
                        TextEntry::make('date_of_birth')->date(),
                        TextEntry::make('id_expires_at')->label('ID expires')->date()->placeholder('—')
                            ->color(fn (Driver $r) => $r->id_expires_at?->isPast() ? 'danger' : null),
                        TextEntry::make('licence_expires_at')->label('Licence expires')->date()->placeholder('—')
                            ->color(fn (Driver $r) => $r->licence_expires_at?->isPast() ? 'danger' : null),
                    ]),
                ]),

            Section::make('Driver')->columnSpan(2)->columns(3)->schema([
                TextEntry::make('user.name')->label('Name')->weight('bold'),
                TextEntry::make('user.phone')->label('Phone')->copyable(),
                TextEntry::make('zone.name')->label('Zone')->placeholder('—'),
                TextEntry::make('status')->badge(),
                TextEntry::make('status_reason')->placeholder('—')->color('danger'),
                TextEntry::make('approved_at')->dateTime()->placeholder('—'),
                TextEntry::make('vehicle.type')->label('Vehicle')->badge(),
                TextEntry::make('vehicle.plate_number')->label('Plate')->placeholder('—'),
                TextEntry::make('vehicle_desc')->label('Make / colour')->state(fn (Driver $r) => trim("{$r->vehicle?->make} {$r->vehicle?->model} {$r->vehicle?->color}") ?: '—'),
                IconEntry::make('background_checked')->boolean(),
                TextEntry::make('code_of_conduct_accepted_at')->label('Code of conduct')->dateTime()->placeholder('Not accepted'),
                TextEntry::make('badges.name')->label('Badges')->badge()->placeholder('None'),
            ]),

            Grid::make(1)->columnSpan(1)->schema([
                Section::make('Live')->columns(2)->schema([
                    IconEntry::make('is_online')->label('Online')->boolean(),
                    TextEntry::make('active_jobs')->label('Active jobs'),
                    TextEntry::make('location_updated_at')->label('Last GPS')->since()->placeholder('—'),
                    TextEntry::make('last_selfie_check_at')->label('Last selfie check')->since()->placeholder('—'),
                ]),
                Section::make('Cash & performance')->columns(2)->schema([
                    TextEntry::make('cash_in_hand')->money('USD')->weight('bold')
                        ->color(fn (Driver $r) => $r->canTakeCashOrders() ? null : 'danger'),
                    TextEntry::make('limit')->label('Cash limit')->state(fn (Driver $r) => $r->effectiveCashLimit())->money('USD'),
                    TextEntry::make('rating_avg')->label('Rating')->formatStateUsing(fn ($state, Driver $r) => $r->rating_count ? number_format($state, 2).' ★ ('.$r->rating_count.')' : 'No ratings'),
                    TextEntry::make('acceptance_rate')->suffix('%'),
                    TextEntry::make('completion_rate')->suffix('%'),
                    TextEntry::make('deliveries_count')->label('Trips'),
                    TextEntry::make('warnings_count')->label('Performance warnings')
                        ->color(fn ($state) => $state ? 'warning' : null)
                        ->hint(fn (Driver $r) => $r->last_warning_at?->diffForHumans()),
                    TextEntry::make('subscription.status')->label('Subscription')->badge(),
                    TextEntry::make('subscription.current_period_end')->label('Paid until')->date()->placeholder('—'),
                ]),
            ]),
        ]);
    }
}
