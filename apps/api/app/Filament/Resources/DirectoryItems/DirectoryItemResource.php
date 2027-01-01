<?php

namespace App\Filament\Resources\DirectoryItems;

use App\Filament\Resources\DirectoryItems\Pages\EditDirectoryItem;
use App\Filament\Resources\DirectoryItems\Pages\ListDirectoryItems;
use App\Filament\Resources\DirectoryItems\Schemas\DirectoryItemForm;
use App\Filament\Resources\DirectoryItems\Tables\DirectoryItemsTable;
use App\Models\DirectoryItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class DirectoryItemResource extends Resource
{
    protected static ?string $model = DirectoryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = '题库管理';

    protected static ?string $navigationLabel = '国家职业目录';

    protected static ?string $modelLabel = '职业资格';

    protected static ?string $pluralModelLabel = '国家职业目录';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return DirectoryItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DirectoryItemsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        // 目录条目以《国家职业资格目录》为准，后台只做维护（改名称 / 部门 / 备注），不新增删除
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDirectoryItems::route('/'),
            'edit' => EditDirectoryItem::route('/{record}/edit'),
        ];
    }
}
