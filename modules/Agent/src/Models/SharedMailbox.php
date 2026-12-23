<?php

declare(strict_types=1);

namespace AcMarche\Agent\Models;

use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A mail list of Active Directory, see agent:sync-mailboxes.
 *
 * @property int $id
 * @property string|null $ldap_guid
 * @property string $email
 * @property string|null $name
 * @property string|null $description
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
}
