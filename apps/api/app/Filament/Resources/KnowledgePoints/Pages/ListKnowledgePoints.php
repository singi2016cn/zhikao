<?php

namespace App\Filament\Resources\KnowledgePoints\Pages;

use App\Filament\Resources\KnowledgePoints\KnowledgePointResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListKnowledgePoints extends ListRecords
{
    protected static string $resource = KnowledgePointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
