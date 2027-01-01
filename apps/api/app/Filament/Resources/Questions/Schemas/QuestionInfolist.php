<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Filament\Support\Options;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class QuestionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('type')
                    ->label('题型')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::TYPES, $state))
                    ->color(fn ($state) => Options::TYPE_COLORS[$state] ?? 'gray'),
                TextEntry::make('difficulty')
                    ->label('难度')
                    ->formatStateUsing(fn ($state) => Options::label(Options::DIFFICULTIES, (int) $state)),
                TextEntry::make('exam.name')
                    ->label('所属考试'),
                TextEntry::make('chapter.name')
                    ->label('所属章节')
                    ->placeholder('—'),
                TextEntry::make('source')
                    ->label('来源')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Options::label(Options::SOURCES, $state))
                    ->color('gray'),
                TextEntry::make('uses')
                    ->label('使用次数'),
                TextEntry::make('stem')
                    ->label('题干')
                    ->columnSpanFull(),
                TextEntry::make('options')
                    ->label('选项')
                    ->html()
                    ->formatStateUsing(fn ($state) => self::renderOptions($state))
                    ->columnSpanFull(),
                TextEntry::make('answer')
                    ->label('正确答案')
                    ->formatStateUsing(fn ($state, $record) => $record->type === 'short'
                        ? '—'
                        : (collect($state ?? [])->map(fn ($a) => strtoupper((string) $a))->implode('、') ?: '—'))
                    ->columnSpanFull(),
                TextEntry::make('reference_answer')
                    ->label('参考答案')
                    ->visible(fn ($record) => $record->type === 'short')
                    ->columnSpanFull(),
                TextEntry::make('explanation')
                    ->label('解析')
                    ->placeholder('—')
                    ->columnSpanFull(),
                TextEntry::make('knowledgePoints.name')
                    ->label('关联知识点')
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->label('创建时间')
                    ->dateTime('Y-m-d H:i'),
                TextEntry::make('updated_at')
                    ->label('更新时间')
                    ->dateTime('Y-m-d H:i'),
            ]);
    }

    private static function renderOptions(mixed $options): string
    {
        $html = '';
        foreach ((array) $options as $opt) {
            if (! is_array($opt) || ! isset($opt['key'])) {
                continue;
            }
            $html .= '<div style="margin-bottom:2px"><b>'.e($opt['key']).'.</b> '.e($opt['text'] ?? '').'</div>';
        }

        return $html !== '' ? $html : '—';
    }
}
