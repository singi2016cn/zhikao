<?php

namespace App\Filament\Resources\Papers\Tables;

use App\Filament\Resources\Attempts\AttemptResource;
use App\Filament\Resources\Papers\PaperResource;
use App\Filament\Support\Options;
use App\Models\Exam;
use App\Models\Paper;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PapersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('title')
                    ->label('试卷名称')
                    ->searchable()
                    ->weight('medium')
                    ->limit(36),
                TextColumn::make('exam.name')
                    ->label('考试')
                    ->limit(16)
                    ->toggleable(),
                TextColumn::make('kind')
                    ->label('卷型')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::kinds(), $state))
                    ->color('gray'),
                TextColumn::make('year')
                    ->label('年份')
                    ->badge()
                    ->color('warning')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('question_count')
                    ->label('题数')
                    ->state(fn (Paper $record) => count($record->question_ids ?? []))
                    ->alignCenter(),
                TextColumn::make('total_score')
                    ->label('满分')
                    ->numeric(decimalPlaces: 0)
                    ->alignCenter(),
                TextColumn::make('duration_min')
                    ->label('时长(分)')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::PAPER_STATUSES, $state))
                    ->color(fn ($state) => match ($state) {
                        'done' => 'success',
                        'in_progress' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('attempts_count')
                    ->label('作答次数')
                    ->counts('attempts')
                    ->alignCenter(),
                TextColumn::make('created_at')
                    ->label('生成时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('exam_id')
                    ->label('考试')
                    ->options(fn () => Exam::query()->orderBy('id')->pluck('name', 'id')->all()),
                SelectFilter::make('kind')
                    ->label('卷型')
                    ->options(Options::kinds()),
                SelectFilter::make('status')
                    ->label('状态')
                    ->options(Options::PAPER_STATUSES),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('查看')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Paper $record) => static::urlFor($record)),
                Action::make('report')
                    ->label('作答记录')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->color('gray')
                    ->url(fn (Paper $record) => AttemptResource::getUrl('index', [
                        'tableFilters' => ['paper_id' => ['value' => $record->id]],
                    ])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function urlFor(Paper $record): string
    {
        return PaperResource::getUrl('view', ['record' => $record]);
    }
}
