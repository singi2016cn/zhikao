<?php

namespace App\Filament\Resources\KnowledgePoints\Pages;

use App\Filament\Resources\KnowledgePoints\KnowledgePointResource;
use Filament\Resources\Pages\CreateRecord;

class CreateKnowledgePoint extends CreateRecord
{
    protected static string $resource = KnowledgePointResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
