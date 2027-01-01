<?php

namespace App\Filament\Resources\Feedbacks\Tables;

use App\Filament\Resources\Feedbacks\FeedbackActions;
use App\Models\Feedback;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class FeedbacksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('编号')->sortable()->width('70px'),
                TextColumn::make('type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Feedback::TYPES[$state] ?? $state)
                    ->color(fn ($state) => $state === 'bug' ? 'danger' : 'info'),
                TextColumn::make('description')
                    ->label('反馈描述')
                    ->limit(40)
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('page_path')
                    ->label('来源页面')
                    ->state(fn (Feedback $record) => $record->context['path'] ?? '—')
                    ->limit(28)
                    ->toggleable(),
                TextColumn::make('images_count')
                    ->label('截图')
                    ->state(fn (Feedback $record) => count($record->images ?? []))
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'primary' : 'gray')
                    ->alignCenter(),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Feedback::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'open' => 'danger',
                        'processing' => 'warning',
                        'resolved' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('submitter')
                    ->label('提交人')
                    ->state(fn (Feedback $record) => $record->user
                        ? $record->user->name
                        : ($record->guest_id ? '游客 ' . substr($record->guest_id, 0, 8) . '…' : '匿名'))
                    ->limit(16)
                    ->toggleable(),
                TextColumn::make('created_at')->label('提交时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('类型')
                    ->options(Feedback::TYPES),
                SelectFilter::make('status')
                    ->label('处理状态')
                    ->options(Feedback::STATUSES),
            ])
            ->recordActions([
                ViewAction::make(),
                FeedbackActions::openOriginal(),
                FeedbackActions::startProcessing(),
                FeedbackActions::resolve(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
