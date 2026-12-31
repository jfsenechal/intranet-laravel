<?php

declare(strict_types=1);

namespace AcMarche\Document\Search;

use AcMarche\App\Search\GlobalSearchHit;
use AcMarche\App\Search\ScoutSearchProvider;
use AcMarche\Document\Filament\Resources\Documents\DocumentResource;
use AcMarche\Document\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends ScoutSearchProvider<Document>
 */
final class DocumentSearchProvider extends ScoutSearchProvider
{
    public function label(): string
    {
        return 'Documents';
    }

    public function icon(): string
    {
        return 'heroicon-o-document-text';
    }

    protected function model(): string
    {
        return Document::class;
    }

    protected function visibleQuery(?User $user): Builder
    {
        return Document::query()->with('category');
    }

    /**
     * @param  Document  $record
     */
    protected function toHit(Model $record): GlobalSearchHit
    {
        $description = collect([
            $record->category?->name,
            Str::limit(strip_tags((string) $record->content), 140),
        ])->filter()->implode(' — ');

        return new GlobalSearchHit(
            title: (string) $record->name,
            url: DocumentResource::getUrl('view', ['record' => $record], panel: 'document-panel'),
            description: $description !== '' ? $description : null,
        );
    }
}
