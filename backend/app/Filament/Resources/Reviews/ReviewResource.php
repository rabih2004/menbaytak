<?php

namespace App\Filament\Resources\Reviews;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Models\Driver;
use App\Models\Kitchen;
use App\Models\Review;
use App\Services\Trust\ReviewService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Moderation: reviews that break the rules are hidden, never edited. */
class ReviewResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'reviews_moderation';

    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['reviewer', 'reviewable', 'order', 'tags', 'reply']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', $state).str_repeat('☆', 5 - $state))
                    ->color(fn ($state) => $state <= 2 ? 'danger' : ($state >= 4 ? 'success' : 'warning'))->sortable(),
                TextColumn::make('reviewable_type')->label('About')->badge(),
                TextColumn::make('reviewable')->label('Kitchen / driver / customer')
                    ->state(fn (Review $r) => match (true) {
                        $r->reviewable instanceof Kitchen => $r->reviewable->name,
                        $r->reviewable instanceof Driver => $r->reviewable->user->name,
                        default => $r->reviewable?->name,
                    }),
                TextColumn::make('comment')->wrap()->limit(120)->placeholder('—'),
                TextColumn::make('tags.name')->badge()->color('gray'),
                TextColumn::make('reviewer.name')->label('By')->description(fn (Review $r) => $r->reviewer_role),
                TextColumn::make('order.number')->label('Order')->fontFamily('mono'),
                IconColumn::make('is_hidden')->label('Hidden')->boolean()->trueColor('danger'),
                TextColumn::make('created_at')->since(),
            ])
            ->filters([
                SelectFilter::make('reviewable_type')->label('About')->options(['kitchen' => 'Kitchens', 'driver' => 'Drivers', 'user' => 'Customers']),
                SelectFilter::make('rating')->options([1 => '1 ★', 2 => '2 ★', 3 => '3 ★', 4 => '4 ★', 5 => '5 ★']),
                TernaryFilter::make('is_hidden'),
                TernaryFilter::make('is_flagged'),
            ])
            ->recordActions([
                Action::make('hide')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->visible(fn (Review $r) => ! $r->is_hidden)
                    ->schema([TextInput::make('reason')->required()->placeholder('e.g. abusive language, fake review')])
                    ->action(function (Review $r, array $data, ReviewService $reviews) {
                        $r->update(['is_hidden' => true, 'hidden_reason' => $data['reason'], 'hidden_by_id' => auth()->id()]);
                        if ($r->reviewable instanceof Kitchen || $r->reviewable instanceof Driver) {
                            $reviews->refreshScore($r->reviewable);
                        }
                    }),
                Action::make('unhide')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->visible(fn (Review $r) => $r->is_hidden)
                    ->action(function (Review $r, ReviewService $reviews) {
                        $r->update(['is_hidden' => false, 'hidden_reason' => null]);
                        if ($r->reviewable instanceof Kitchen || $r->reviewable instanceof Driver) {
                            $reviews->refreshScore($r->reviewable);
                        }
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }
}
