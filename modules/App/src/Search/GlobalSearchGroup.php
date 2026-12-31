<?php

declare(strict_types=1);

namespace AcMarche\App\Search;

use Illuminate\Support\Collection;

/**
 * The results of one module for a search term.
 */
final readonly class GlobalSearchGroup
{
    /**
     * @param  Collection<int, GlobalSearchHit>  $hits
     */
    public function __construct(
        public string $label,
        public string $icon,
        public Collection $hits,
        public bool $failed = false,
    ) {}
}
