<?php

namespace App\Filament\Resources\Drivers\RelationManagers;

use App\Filament\Support\KycDocumentsTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return KycDocumentsTable::configure($table);
    }
}
