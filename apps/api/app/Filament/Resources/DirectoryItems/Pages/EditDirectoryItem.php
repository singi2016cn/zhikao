<?php

namespace App\Filament\Resources\DirectoryItems\Pages;

use App\Filament\Resources\DirectoryItems\DirectoryItemResource;
use Filament\Resources\Pages\EditRecord;

class EditDirectoryItem extends EditRecord
{
    protected static string $resource = DirectoryItemResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
