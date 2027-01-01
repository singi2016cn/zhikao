<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Support\QuestionPayload;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditQuestion extends EditRecord
{
    protected static string $resource = QuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['kp_ids'] = $this->getRecord()->knowledgePoints()->pluck('knowledge_points.id')->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return QuestionPayload::normalizeFormData($data);
    }

    protected function afterSave(): void
    {
        $kpIds = array_values(array_filter(array_map('intval', (array) ($this->data['kp_ids'] ?? []))));
        $this->record->knowledgePoints()->sync($kpIds);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
