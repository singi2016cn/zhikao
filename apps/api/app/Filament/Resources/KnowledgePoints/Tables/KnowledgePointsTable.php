<?php

namespace App\Filament\Resources\KnowledgePoints\Tables;

use App\Filament\Support\Options;
use App\Models\Chapter;
use App\Models\Exam;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class KnowledgePointsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('exam.name')
                    ->label('考试')
                    ->limit(16)
                    ->toggleable(),
                TextColumn::make('chapter.name')
                    ->label('章节')
                    ->searchable()
                    ->limit(18)
                    ->placeholder('—'),
                TextColumn::make('name')
                    ->label('知识点')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn ($record) => $record->summary ?: null)
                    ->limit(50),
                TextColumn::make('importance')
                    ->label('重要度')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::importanceLevels(), (int) $state))
                    ->color(fn ($state) => Options::importanceColor((int) $state))
                    ->sortable(),
                TextColumn::make('questions_count')
                    ->label('题目数')
                    ->counts('questions')
                    ->alignCenter(),
                TextColumn::make('created_at')
                    ->label('创建时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('exam_id')
                    ->label('考试')
                    ->options(fn () => Exam::query()->orderBy('id')->pluck('name', 'id')->all()),
                SelectFilter::make('chapter_id')
                    ->label('章节')
                    ->options(fn () => Chapter::query()->with('exam:id,short_name,name')->orderBy('exam_id')->orderBy('position')->get()
                        ->mapWithKeys(fn (Chapter $c) => [$c->id => '['.($c->exam?->short_name ?: $c->exam?->name).'] '.$c->name])
                        ->all())
                    ->searchable(),
                SelectFilter::make('importance')
                    ->label('重要度')
                    ->options(Options::importanceLevels()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
