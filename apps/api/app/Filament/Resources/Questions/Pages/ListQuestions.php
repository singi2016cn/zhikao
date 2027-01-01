<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Support\Options;
use App\Filament\Support\QuestionImporter;
use App\Models\Chapter;
use App\Models\Exam;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListQuestions extends ListRecords
{
    protected static string $resource = QuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importJson')
                ->label('批量导入 JSON')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->modalHeading('批量导入题目（JSON）')
                ->modalDescription('粘贴 AI 生成的题目 JSON。支持题目数组或 {"questions": [...]}；每题字段：type（single / multiple / judge / short）、stem、options、answer、explanation、difficulty（1-5）、reference_answer、kp_names（按名称匹配本考试的知识点）、chapter（章节名称，可选）。')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('开始导入')
                ->schema([
                    Select::make('exam_id')
                        ->label('导入到考试')
                        ->options(fn () => Exam::query()->orderBy('id')->pluck('name', 'id')->all())
                        ->required()
                        ->live(),
                    Select::make('chapter_id')
                        ->label('默认章节（可选）')
                        ->options(fn (Get $get) => filled($get('exam_id'))
                            ? Chapter::query()->where('exam_id', $get('exam_id'))->orderBy('position')->pluck('name', 'id')->all()
                            : [])
                        ->helperText('题目自带 chapter 字段时优先按题目里的章节匹配。'),
                    Textarea::make('payload')
                        ->label('题目 JSON')
                        ->rows(14)
                        ->required()
                        ->placeholder('[{"type":"single","stem":"……","options":[{"key":"A","text":"……"}],"answer":["A"],"explanation":"……","difficulty":2,"kp_names":["知识点名称"]}]'),
                ])
                ->action(function (array $data) {
                    try {
                        $exam = Exam::findOrFail($data['exam_id']);
                        $result = QuestionImporter::import($exam, isset($data['chapter_id']) && $data['chapter_id'] !== '' ? (int) $data['chapter_id'] : null, (string) $data['payload']);
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('导入失败')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    $body = "共 {$result['total']} 题，成功 {$result['imported']} 题";
                    if ($result['errors'] !== []) {
                        $shown = array_slice($result['errors'], 0, 5);
                        $body .= '，跳过 '.count($result['errors']).' 题：'.implode('；', $shown);
                        if (count($result['errors']) > 5) {
                            $body .= '……';
                        }
                    }

                    $notification = Notification::make()
                        ->title($result['imported'] > 0 ? '导入完成' : '未导入任何题目')
                        ->body($body);

                    ($result['errors'] === [] && $result['imported'] > 0 ? $notification->success() : ($result['imported'] > 0 ? $notification->warning() : $notification->danger()))
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
