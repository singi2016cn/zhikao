<?php

namespace App\Filament\Resources\Attempts\Tables;

use App\Filament\Resources\Papers\PaperResource;
use App\Filament\Support\Options;
use App\Models\Attempt;
use App\Models\Exam;
use App\Models\Paper;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AttemptsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('exam.name')
                    ->label('考试')
                    ->limit(14)
                    ->toggleable(),
                TextColumn::make('paper.title')
                    ->label('试卷')
                    ->limit(28)
                    ->searchable(),
                TextColumn::make('learner')
                    ->label('作答者')
                    ->state(fn (Attempt $record) => $record->user_id
                        ? (User::whereKey($record->user_id)->value('name') ?? '用户 #'.$record->user_id)
                        : ($record->guest_id ? '游客 '.substr((string) $record->guest_id, 0, 8) : '公共'))
                    ->badge()
                    ->color(fn (Attempt $record) => $record->user_id ? 'success' : 'gray')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::ATTEMPT_STATUSES, $state))
                    ->color(fn ($state) => $state === 'submitted' ? 'success' : 'warning'),
                TextColumn::make('score')
                    ->label('得分')
                    ->formatStateUsing(fn ($state, Attempt $record) => rtrim(rtrim(number_format((float) $state, 1, '.', ''), '0'), '.').' / '.rtrim(rtrim(number_format((float) $record->total_score, 1, '.', ''), '0'), '.'))
                    ->sortable(),
                TextColumn::make('rate')
                    ->label('得分率')
                    ->state(fn (Attempt $record) => $record->total_score > 0 ? round($record->score / $record->total_score * 100).'%' : '—')
                    ->alignCenter(),
                TextColumn::make('correct_count')->label('答对')->alignCenter(),
                TextColumn::make('wrong_count')->label('答错')->alignCenter(),
                TextColumn::make('duration_sec')
                    ->label('用时')
                    ->formatStateUsing(fn ($state) => $state > 0 ? intdiv((int) $state, 60).'分'.((int) $state % 60).'秒' : '—')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('submitted_at')
                    ->label('交卷时间')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('开始时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('exam_id')
                    ->label('考试')
                    ->options(fn () => Exam::query()->orderBy('id')->pluck('name', 'id')->all()),
                SelectFilter::make('paper_id')
                    ->label('试卷')
                    ->options(fn () => Paper::query()->orderByDesc('id')->pluck('title', 'id')->all())
                    ->searchable(),
                SelectFilter::make('status')
                    ->label('状态')
                    ->options(Options::ATTEMPT_STATUSES),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('paper')
                    ->label('试卷')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->url(fn (Attempt $record) => PaperResource::getUrl('view', ['record' => $record->paper_id])),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
