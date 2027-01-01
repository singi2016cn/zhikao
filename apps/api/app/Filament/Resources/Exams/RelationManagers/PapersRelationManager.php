<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use App\Filament\Resources\Papers\PaperResource;
use App\Filament\Support\Options;
use App\Models\Paper;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PapersRelationManager extends RelationManager
{
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'papers';

    protected static ?string $title = '试卷';

    protected static ?string $modelLabel = '试卷';

    protected static ?string $pluralModelLabel = '试卷';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('试卷名称')
                    ->searchable()
                    ->weight('medium')
                    ->url(fn (Paper $record) => PaperResource::getUrl('view', ['record' => $record])),
                TextColumn::make('kind')
                    ->label('卷型')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::kinds(), $state))
                    ->color('gray'),
                TextColumn::make('question_count')
                    ->label('题数')
                    ->state(fn (Paper $record) => count($record->question_ids ?? []))
                    ->alignCenter(),
                TextColumn::make('total_score')
                    ->label('满分')
                    ->numeric(decimalPlaces: 0),
                TextColumn::make('duration_min')
                    ->label('时长(分)'),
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
            ->filters([])
            ->headerActions([])
            ->recordActions([
                Action::make('view')
                    ->label('查看')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Paper $record) => PaperResource::getUrl('view', ['record' => $record])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
