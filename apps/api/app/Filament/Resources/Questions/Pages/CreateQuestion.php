<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Support\QuestionPayload;
use Filament\Resources\Pages\CreateRecord;

class CreateQuestion extends CreateRecord
{
    protected static string $resource = QuestionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = QuestionPayload::normalizeFormData($data);

        return $data;
    }

    protected function afterCreate(): void
    {
        $kpIds = array_values(array_filter(array_map('intval', (array) ($this->data['kp_ids'] ?? []))));
        $this->record->knowledgePoints()->sync($kpIds);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
