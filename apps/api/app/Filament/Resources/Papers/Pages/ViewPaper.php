<?php

namespace App\Filament\Resources\Papers\Pages;

use App\Filament\Resources\Attempts\AttemptResource;
use App\Filament\Resources\Papers\PaperResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPaper extends ViewRecord
{
    protected static string $resource = PaperResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('attempts')
                ->label('作答记录')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('gray')
                ->url(fn () => AttemptResource::getUrl('index', [
                    'tableFilters' => ['paper_id' => ['value' => $this->getRecord()->id]],
                ])),
            DeleteAction::make(),
        ];
    }
}
