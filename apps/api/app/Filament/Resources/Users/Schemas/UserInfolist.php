<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('账号信息')
                    ->schema([
                        TextEntry::make('name')->label('姓名'),
                        TextEntry::make('email')->label('邮箱'),
                        IconEntry::make('is_admin')->label('管理员')->boolean(),
                        TextEntry::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i'),
                        TextEntry::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
