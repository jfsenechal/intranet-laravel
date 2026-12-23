<?php

declare(strict_types=1);

namespace AcMarche\Agent\Ldap;

/**
 * Outcome of one run of FolderSynchronizer or MailboxSynchronizer. A failed run carries the reason and changed nothing.
 */
final readonly class DirectorySyncResult
{
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $deleted = 0,
        public int $profilesChanged = 0,
        public string $linked = 'folders',
        public ?string $error = null,
    ) {}

    public static function failed(string $error): self
    {
        return new self(error: $error);
    }

    public function succeeded(): bool
    {
        return $this->error === null;
    }

    /**
     * @return list<string>
     */
    public function summary(): array
    {
        if (! $this->succeeded()) {
            return [(string) $this->error];
        }

        return [
            $this->created.' created, '.$this->updated.' updated, '.$this->deleted.' deleted.',
            $this->profilesChanged.' profile(s) with changed '.$this->linked.'.',
        ];
    }
}
