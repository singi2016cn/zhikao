<?php

namespace App\Filament\Resources\DirectoryItems\Tables;

use App\Models\DirectoryItem;
use App\Support\Directory;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DirectoryItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('seq')
                    ->label('序号')
                    ->sortable()
                    ->alignCenter()
                    ->width(60),
                TextColumn::make('name')
                    ->label('职业资格名称')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (DirectoryItem $record) => $record->department ?: null),
                TextColumn::make('track')
                    ->label('大类')
                    ->formatStateUsing(fn ($state) => DirectoryItem::TRACKS[$state] ?? $state)
                    ->badge()
                    ->color(fn ($state) => $state === DirectoryItem::TRACK_TECH ? 'info' : 'gray'),
                TextColumn::make('qualification_type')
                    ->label('资格类别')
                    ->formatStateUsing(fn ($state) => DirectoryItem::TYPES[$state] ?? $state)
                    ->badge()
                    ->color(fn ($state) => $state === DirectoryItem::TYPE_ADMISSION ? 'warning' : 'success'),
                TextColumn::make('popularity')
                    ->label('热度排名')
                    ->sortable()
                    ->alignCenter()
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? '#'.$state : '—')
                    ->color(fn ($state) => $state && $state <= Directory::HOT_LIMIT ? 'danger' : 'gray')
                    ->description(fn (DirectoryItem $record) => $record->popularity && $record->popularity <= Directory::HOT_LIMIT ? '热门' : null),
                TextColumn::make('exams_count')
                    ->label('已上线考试')
                    ->counts('exams')
                    ->alignCenter()
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'primary' : 'gray'),
                TextColumn::make('note')
                    ->label('备注')
                    ->limit(36)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('更新时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('track')
                    ->label('资格大类')
                    ->options(DirectoryItem::TRACKS),
                SelectFilter::make('qualification_type')
                    ->label('资格类别')
                    ->options(DirectoryItem::TYPES),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
