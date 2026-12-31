<?php

declare(strict_types=1);

namespace AcMarche\App\Search;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A module taking part in the intranet-wide search.
 *
 * Register an implementation from the module's service provider with
 * `$this->app->tag([MyProvider::class], GlobalSearch::PROVIDERS_TAG)`.
 */
interface GlobalSearchProvider
{
    /**
     * Heading of the module's group of results.
     */
    public function label(): string;

    public function icon(): string;

    /**
     * The hits the user may open, most relevant first.
     *
     * @return Collection<int, GlobalSearchHit>
     */
    public function search(string $term, ?User $user, int $limit): Collection;
}
