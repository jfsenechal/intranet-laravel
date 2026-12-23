<?php

declare(strict_types=1);

namespace AcMarche\Agent\Models;

use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A mail list of Active Directory, whose members are synced, or a service mailbox
 * (is_service), whose members are managed by hand. See agent:sync-mailboxes.
 *
 * @property int $id
 * @property string|null $ldap_guid
 * @property string $email
 * @property string|null $name
 * @property string|null $description
 * @property bool $is_service
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Profile> $profiles
 */
#[Connection('maria-agent')]
#[Fillable([
    'ldap_guid',
    'email',
    'name',
    'description',
    'is_service',
])]
final class SharedMailbox extends Model
{
    /**
     * @return BelongsToMany<Profile>
     */
    public function profiles(): BelongsToMany
    {
        return $this->belongsToMany(Profile::class, 'profile_shared_mailbox')
            ->withPivot('suggestion');
    }

    /**
     * Status of the link to a profile, from its suggestion pivot value.
     */
    public function linkStatus(bool $suggestion): string
    {
        return match (true) {
            $this->is_service => 'Géré manuellement',
            $suggestion => 'Suggéré',
            default => 'Active Directory',
        };
    }

    protected function casts(): array
    {
        return [
            'is_service' => 'boolean',
        ];
    }
}
