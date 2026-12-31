<?php

declare(strict_types=1);

namespace AcMarche\App\Search;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Searches a Scout-indexed model, then reloads the hits through an Eloquent
 * query so the user's visibility rules are applied by the database, not by
 * the index (which knows nothing about who is asking).
 *
 * @template TModel of Model
 */
abstract class ScoutSearchProvider implements GlobalSearchProvider
{
    /**
     * Keys fetched from the index for each requested hit, to keep enough
     * candidates once the visibility query has filtered some of them out.
     */
    protected const int CANDIDATES_PER_HIT = 5;

    /**
     * @return class-string<TModel>
     */
    abstract protected function model(): string;

    /**
     * The records of the model the user may open.
     *
     * @return Builder<TModel>
     */
    abstract protected function visibleQuery(?User $user): Builder;

    /**
     * @param  TModel  $record
     */
    abstract protected function toHit(Model $record): GlobalSearchHit;

    /**
     * @return Collection<int, GlobalSearchHit>
     */
    final public function search(string $term, ?User $user, int $limit): Collection
    {
        $modelClass = $this->model();

        $keys = $modelClass::search($term)
            ->take($limit * static::CANDIDATES_PER_HIT)
            ->keys()
            ->values();

        if ($keys->isEmpty()) {
            return new Collection();
        }

        $rank = $keys->flip();

        return $this->visibleQuery($user)
            ->whereKey($keys->all())
            ->get()
            ->sortBy(fn (Model $record): int => $rank[$record->getKey()] ?? PHP_INT_MAX)
            ->take($limit)
            ->map(fn (Model $record): GlobalSearchHit => $this->toHit($record))
            ->values()
            ->toBase();
    }
}
