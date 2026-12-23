<?php

declare(strict_types=1);

namespace AcMarche\Agent\Filament\Resources\SharedMailboxes\Pages;

use AcMarche\Agent\Filament\Resources\SharedMailboxes\Schemas\SharedMailboxInfolist;
use AcMarche\Agent\Filament\Resources\SharedMailboxes\SharedMailboxResource;
use AcMarche\Agent\Models\SharedMailbox;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Override;

final class ViewSharedMailbox extends ViewRecord
{
    #[Override]
    protected static string $resource = SharedMailboxResource::class;

    public function getTitle(): string
    {
        /** @var SharedMailbox $record */
        $record = $this->record;

        return 'Mailbox '.$record->email;
    }

    public function infolist(Schema $schema): Schema
    {
        return SharedMailboxInfolist::configure($schema);
    }
}
