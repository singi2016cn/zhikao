<?php

namespace App\Filament\Resources\Questions\Tables;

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

class QuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('type')
                    ->label('题型')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::TYPES, $state))
                    ->color(fn ($state) => Options::TYPE_COLORS[$state] ?? 'gray'),
                TextColumn::make('stem')
                    ->label('题干')
                    ->searchable()
                    ->limit(70)
                    ->wrap()
                    ->tooltip(fn ($record) => $record->stem),
                TextColumn::make('exam.name')
                    ->label('考试')
                    ->toggleable()
                    ->limit(18),
                TextColumn::make('chapter.name')
                    ->label('章节')
                    ->placeholder('—')
                    ->toggleable()
                    ->limit(16),
                TextColumn::make('difficulty')
                    ->label('难度')
                    ->formatStateUsing(fn ($state) => Options::label(Options::DIFFICULTIES, (int) $state))
                    ->sortable(),
                TextColumn::make('year')
                    ->label('年份')
                    ->badge()
                    ->color('warning')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('source')
                    ->label('来源')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::SOURCES, $state))
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('uses')
                    ->label('使用')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('更新时间')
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
                SelectFilter::make('type')
                    ->label('题型')
                    ->options(Options::TYPES),
                SelectFilter::make('difficulty')
                    ->label('难度')
                    ->options(Options::DIFFICULTIES),
                SelectFilter::make('source')
                    ->label('来源')
                    ->options(Options::SOURCES),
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
