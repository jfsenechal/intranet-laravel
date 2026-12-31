<?php

declare(strict_types=1);

namespace AcMarche\News\Search;

use AcMarche\App\Search\GlobalSearchHit;
use AcMarche\App\Search\ScoutSearchProvider;
use AcMarche\News\Filament\Resources\News\NewsResource;
use AcMarche\News\Models\News;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends ScoutSearchProvider<News>
 */
final class NewsSearchProvider extends ScoutSearchProvider
{
    public function label(): string
    {
        return 'Actualités';
    }

    public function icon(): string
    {
        return 'heroicon-o-newspaper';
    }

    protected function model(): string
    {
        return News::class;
    }

    protected function visibleQuery(?User $user): Builder
    {
        return News::query()->visibleTo($user);
    }

    /**
     * @param  News  $record
     */
    protected function toHit(Model $record): GlobalSearchHit
    {
        return new GlobalSearchHit(
            title: (string) $record->name,
            url: NewsResource::getUrl('view', ['record' => $record], panel: 'news-panel'),
            description: Str::limit(strip_tags((string) ($record->excerpt ?: $record->content)), 160),
        );
    }
}
