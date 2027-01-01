<?php

namespace App\Filament\Resources\Feedbacks\Pages;

use App\Filament\Resources\Feedbacks\FeedbackActions;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFeedback extends ViewRecord
{
    protected static string $resource = FeedbackResource::class;

    protected function getHeaderActions(): array
    {
        return [
            FeedbackActions::openOriginal(),
            FeedbackActions::openLocal(),
            FeedbackActions::startProcessing(),
            FeedbackActions::resolve(),
            FeedbackActions::reopen(),
            DeleteAction::make(),
        ];
    }
}
