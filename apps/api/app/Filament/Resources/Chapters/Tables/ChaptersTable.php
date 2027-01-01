<?php

namespace App\Filament\Resources\Chapters\Tables;

use App\Models\Exam;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ChaptersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('exam_id')
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('exam.name')
                    ->label('所属考试')
                    ->searchable()
                    ->limit(20),
                TextColumn::make('position')
                    ->label('排序')
                    ->sortable()
                    ->alignCenter()
                    ->width('70px'),
                TextColumn::make('name')
                    ->label('章节名称')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn ($record) => $record->description ?: null),
                TextColumn::make('kps_count')
                    ->label('知识点')
                    ->counts('kps')
                    ->alignCenter(),
                TextColumn::make('questions_count')
                    ->label('题目')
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
