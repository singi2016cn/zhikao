<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Attempts\AttemptResource;
use App\Filament\Support\Options;
use App\Models\Attempt;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class RecentAttempts extends TableWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('最近作答')
            ->description('点击「查看」可打开逐题作答明细')
            ->query(fn (): Builder => Attempt::query()->with(['exam:id,name', 'paper:id,title']))
            ->defaultSort('id', 'desc')
            ->defaultPaginationPageOption(8)
            ->columns([
                TextColumn::make('id')->label('ID'),
                TextColumn::make('exam.name')->label('考试')->limit(18),
                TextColumn::make('paper.title')->label('试卷')->limit(30),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::ATTEMPT_STATUSES, $state))
                    ->color(fn ($state) => $state === 'submitted' ? 'success' : 'warning'),
                TextColumn::make('score')
                    ->label('得分')
                    ->formatStateUsing(fn ($state, Attempt $record) => rtrim(rtrim(number_format((float) $state, 1, '.', ''), '0'), '.').' / '.rtrim(rtrim(number_format((float) $record->total_score, 1, '.', ''), '0'), '.')),
                TextColumn::make('submitted_at')
                    ->label('交卷时间')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('—'),
            ])
            ->filters([])
            ->headerActions([])
            ->recordActions([
                Action::make('view')
                    ->label('查看')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Attempt $record) => AttemptResource::getUrl('view', ['record' => $record])),
            ])
            ->toolbarActions([]);
    }
}
