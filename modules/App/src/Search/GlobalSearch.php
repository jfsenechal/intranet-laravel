<?php

declare(strict_types=1);

namespace AcMarche\App\Search;

use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Runs a search term through every module registered under {@see self::PROVIDERS_TAG}.
 */
final readonly class GlobalSearch
{
    public const string PROVIDERS_TAG = 'global-search.providers';

    public const int MINIMUM_TERM_LENGTH = 2;

    public function __construct(private Container $container) {}

    /**
     * One group per module that found something, or that failed: an
     * unreachable index must not hide the other modules' results.
     *
     * @return Collection<int, GlobalSearchGroup>
     */
    public function search(string $term, ?User $user, int $limitPerModule = 5): Collection
    {
        $term = mb_trim($term);

        if (mb_strlen($term) < self::MINIMUM_TERM_LENGTH) {
            return new Collection();
        }

        return $this->providers()
            ->map(function (GlobalSearchProvider $provider) use ($term, $user, $limitPerModule): GlobalSearchGroup {
                try {
                    $hits = $provider->search($term, $user, $limitPerModule);
                } catch (Throwable $throwable) {
                    report($throwable);

                    return new GlobalSearchGroup($provider->label(), $provider->icon(), new Collection(), failed: true);
                }

                return new GlobalSearchGroup($provider->label(), $provider->icon(), $hits);
            })
            ->filter(fn (GlobalSearchGroup $group): bool => $group->failed || $group->hits->isNotEmpty())
            ->values();
    }

    /**
     * @return Collection<int, GlobalSearchProvider>
     */
    public function providers(): Collection
    {
        return collect($this->container->tagged(self::PROVIDERS_TAG));
    }
}
