<?php

namespace App\Filament\Resources\Exams\Tables;

use App\Filament\Support\Options;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ExamsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('name')
                    ->label('考试名称')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn ($record) => $record->short_name ?: null),
                TextColumn::make('category')
                    ->label('类别')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('directoryItem.name')
                    ->label('国家职业资格')
                    ->placeholder('未关联')
                    ->limit(24)
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('chapters_count')
                    ->label('章节')
                    ->counts('chapters')
                    ->alignCenter(),
                TextColumn::make('knowledge_points_count')
                    ->label('知识点')
                    ->counts('knowledgePoints')
                    ->alignCenter(),
                TextColumn::make('questions_count')
                    ->label('题目')
                    ->counts('questions')
                    ->alignCenter(),
                TextColumn::make('papers_count')
                    ->label('试卷')
                    ->counts('papers')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('duration_min')
                    ->label('时长(分)')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('pass_ratio')
                    ->label('及格线')
                    ->formatStateUsing(fn ($state) => round((float) $state * 100).'%')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('exam_date')
                    ->label('考试日期')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('更新时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('类别')
                    ->options(Options::EXAM_CATEGORIES),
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
