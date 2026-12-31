<?php

declare(strict_types=1);

namespace AcMarche\App\Search;

final readonly class GlobalSearchHit
{
    public function __construct(
        public string $title,
        public string $url,
        public ?string $description = null,
    ) {}
}
