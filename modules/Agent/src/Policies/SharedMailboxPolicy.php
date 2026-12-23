<?php

declare(strict_types=1);

namespace AcMarche\Agent\Policies;

use AcMarche\Agent\Policies\Concerns\AgentAuthorization;
use App\Models\User;

final class SharedMailboxPolicy
{
    use AgentAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user): bool
    {
        return $this->isAdmin($user);
    }

    /**
     * Shared mailboxes mirror the mail lists of Active Directory, see agent:sync-mailboxes.
     */
    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function restore(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }
}
