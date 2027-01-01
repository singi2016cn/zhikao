<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ChaptersRelationManager extends RelationManager
{
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'chapters';

    protected static ?string $title = '章节';

    protected static ?string $modelLabel = '章节';

    protected static ?string $pluralModelLabel = '章节';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('章节名称')
                    ->required()
                    ->maxLength(120)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->label('章节说明')
                    ->rows(2)
                    ->columnSpanFull(),
                TextInput::make('position')
                    ->label('排序号')
                    ->numeric()
                    ->integer()
                    ->default(0)
                    ->helperText('数字越小越靠前'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('position')
                    ->label('排序')
                    ->sortable()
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
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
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
