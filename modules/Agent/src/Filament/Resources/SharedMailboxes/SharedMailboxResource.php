<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\SharedMailboxes;

use AcMarche\Agent\Filament\Resources\SharedMailboxes\Pages\ListSharedMailboxes;
use AcMarche\Agent\Filament\Resources\SharedMailboxes\Pages\ViewSharedMailbox;
use AcMarche\Agent\Filament\Resources\SharedMailboxes\Schemas\SharedMailboxInfolist;
use AcMarche\Agent\Filament\Resources\SharedMailboxes\Tables\SharedMailboxTables;
use AcMarche\Agent\Models\SharedMailbox;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Override;
use UnitEnum;

final class SharedMailboxResource extends Resource
{
    #[Override]
    protected static ?string $model = SharedMailbox::class;

    #[Override]
    protected static ?int $navigationSort = 4;

    protected static string|UnitEnum|null $navigationGroup = 'Paramètres';

    #[Override]
    protected static ?string $recordTitleAttribute = 'email';

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-envelope';
    }

    public static function getNavigationLabel(): string
    {
        return 'Mailboxes partagées';
    }

    public static function getModelLabel(): string
    {
        return 'mailbox partagée';
    }

    public static function getPluralModelLabel(): string
    {
        return 'mailboxes partagées';
    }

    public static function infolist(Schema $schema): Schema
    {
        return SharedMailboxInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SharedMailboxTables::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSharedMailboxes::route('/'),
            'view' => ViewSharedMailbox::route('/{record}'),
        ];
    }
}
