<?php

namespace App\Filament\Resources\Subscriptions\Tables;

use App\Models\ExamSubscription;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SubscriptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->label('邮箱')->searchable()->weight('medium')->copyable(),
                TextColumn::make('directoryItem.name')->label('考试分类')->searchable()->limit(24),
                TextColumn::make('exam.name')->label('订阅方向')->placeholder('整个分类')->limit(24),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state) => ExamSubscription::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('source')->label('来源')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label('订阅时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('directory_item_id')
                    ->label('考试分类')
                    ->relationship('directoryItem', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('状态')
                    ->options(ExamSubscription::STATUSES),
            ])
            ->recordActions([
                DeleteAction::make()->label('删除'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
