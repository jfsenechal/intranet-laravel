<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\Folders\Pages;

use AcMarche\Agent\Filament\Resources\Folders\FolderResource;
use AcMarche\Agent\Filament\Resources\Folders\Schemas\FolderInfolist;
use AcMarche\Agent\Models\Folder;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Override;

final class ViewFolder extends ViewRecord
{
    #[Override]
    protected static string $resource = FolderResource::class;

    public function getTitle(): string
    {
        /** @var Folder $record */
        $record = $this->record;

        return 'Dossier '.$record->label();
    }

    public function infolist(Schema $schema): Schema
    {
        return FolderInfolist::configure($schema);
    }
}
