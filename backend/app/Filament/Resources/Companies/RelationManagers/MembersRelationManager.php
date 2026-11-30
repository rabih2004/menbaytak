<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Enums\CompanyRole;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** People who buy for the business, their role and (optionally) the one branch they order for. */
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'People';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('user_id')
                ->label('Person')
                ->required()
                ->searchable()
                ->getSearchResultsUsing(fn (string $search) => User::where('is_staff', false)
                    ->where(fn ($q) => $q->where('phone', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->limit(30)->get()
                    ->mapWithKeys(fn (User $u) => [$u->id => trim("{$u->name} · {$u->phone}", ' ·')]))
                ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? trim("{$u->name} · {$u->phone}", ' ·') : null)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('company_id', $this->getOwnerRecord()->id))
                ->disabledOn('edit'),
            Select::make('role')->options(CompanyRole::class)->required()->default(CompanyRole::Buyer),
            Select::make('branch_id')->label('Branch')
                ->options(fn () => $this->getOwnerRecord()->branches()->pluck('name', 'id'))
                ->placeholder('All branches'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'branch']))
            ->columns([
                TextColumn::make('user.name')->label('Name')->weight('bold'),
                TextColumn::make('user.phone')->label('Phone'),
                TextColumn::make('role')->badge(),
                TextColumn::make('branch.name')->label('Branch')->placeholder('All branches'),
                TextColumn::make('created_at')->label('Added')->date(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
