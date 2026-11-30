<?php

namespace App\Filament\Resources\Reports;

use App\Filament\Concerns\HasModulePermission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Reports\Pages\ListReports;
use App\Models\Kitchen;
use App\Models\Report;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Safety and abuse reports. A food-safety report pauses the kitchen until handled here. */
class ReportResource extends Resource
{
    use HasModulePermission;

    protected static string $permission = 'support';

    protected static ?string $model = Report::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Safety report';

    public static function getNavigationBadge(): ?string
    {
        $n = Report::where('status', 'open')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['reporter', 'reportable', 'order', 'handledBy']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('type')->badge()->color(fn (string $state) => $state === 'food_safety' ? 'danger' : 'warning'),
                TextColumn::make('reportable_type')->label('About')->badge()->color('gray'),
                TextColumn::make('reportable')->label('Target')
                    ->state(fn (Report $r) => $r->reportable instanceof Kitchen ? $r->reportable->name : ($r->reportable->name ?? '#'.$r->reportable_id)),
                TextColumn::make('details')->wrap()->limit(100),
                TextColumn::make('reporter.name')->label('Reported by'),
                TextColumn::make('order.number')->label('Order')->fontFamily('mono')->placeholder('—'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                TextColumn::make('handledBy.name')->label('Handled by')->placeholder('—'),
                TextColumn::make('created_at')->since(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['open' => 'Open', 'resolved' => 'Resolved'])->default('open'),
                SelectFilter::make('type')->options(['food_safety' => 'Food safety', 'fake_review' => 'Fake review', 'harassment' => 'Harassment', 'fraud' => 'Fraud', 'other' => 'Other']),
            ])
            ->recordActions([
                Action::make('handle')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->color('primary')
                    ->visible(fn (Report $r) => $r->status === 'open')
                    ->schema(fn (Report $r) => [
                        Select::make('decision')->required()->options(array_filter([
                            'dismiss' => 'Dismiss — no issue found',
                            'warn' => 'Warn and keep active',
                            'lift_pause' => $r->reportable instanceof Kitchen ? 'Lift the safety pause' : null,
                            'suspend' => $r->reportable instanceof Kitchen ? 'Suspend the kitchen' : null,
                        ])),
                        Textarea::make('outcome')->required(),
                    ])
                    ->action(function (Report $r, array $data) {
                        if ($r->reportable instanceof Kitchen) {
                            match ($data['decision']) {
                                'lift_pause', 'dismiss', 'warn' => $r->reportable->pause_reason === 'food_safety_review'
                                    ? $r->reportable->update(['is_paused' => false, 'pause_reason' => null])
                                    : null,
                                'suspend' => $r->reportable->update(['status' => 'suspended', 'status_reason' => $data['outcome']]),
                            };
                        }

                        $r->update(['status' => 'resolved', 'outcome' => "[{$data['decision']}] {$data['outcome']}", 'handled_by_id' => auth()->id()]);
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListReports::route('/')];
    }
}
