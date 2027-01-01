<?php

namespace App\Filament\Resources\KnowledgePoints;

use App\Filament\Resources\KnowledgePoints\Pages\CreateKnowledgePoint;
use App\Filament\Resources\KnowledgePoints\Pages\EditKnowledgePoint;
use App\Filament\Resources\KnowledgePoints\Pages\ListKnowledgePoints;
use App\Filament\Resources\KnowledgePoints\Pages\ViewKnowledgePoint;
use App\Filament\Resources\KnowledgePoints\Schemas\KnowledgePointForm;
use App\Filament\Resources\KnowledgePoints\Schemas\KnowledgePointInfolist;
use App\Filament\Resources\KnowledgePoints\Tables\KnowledgePointsTable;
use App\Models\KnowledgePoint;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class KnowledgePointResource extends Resource
{
    protected static ?string $model = KnowledgePoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static string|UnitEnum|null $navigationGroup = '题库管理';

    protected static ?string $navigationLabel = '知识点';

    protected static ?string $modelLabel = '知识点';

    protected static ?string $pluralModelLabel = '知识点';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return KnowledgePointForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return KnowledgePointInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KnowledgePointsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKnowledgePoints::route('/'),
            'create' => CreateKnowledgePoint::route('/create'),
            'view' => ViewKnowledgePoint::route('/{record}'),
            'edit' => EditKnowledgePoint::route('/{record}/edit'),
        ];
    }
}
