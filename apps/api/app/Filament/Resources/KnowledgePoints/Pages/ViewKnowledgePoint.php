<?php

namespace App\Filament\Resources\KnowledgePoints\Pages;

use App\Filament\Resources\KnowledgePoints\KnowledgePointResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewKnowledgePoint extends ViewRecord
{
    protected static string $resource = KnowledgePointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
