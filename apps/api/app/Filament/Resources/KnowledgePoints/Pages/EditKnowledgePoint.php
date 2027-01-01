<?php

namespace App\Filament\Resources\KnowledgePoints\Pages;

use App\Filament\Resources\KnowledgePoints\KnowledgePointResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditKnowledgePoint extends EditRecord
{
    protected static string $resource = KnowledgePointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
