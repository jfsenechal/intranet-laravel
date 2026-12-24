<?php

declare(strict_types=1);

namespace AcMarche\Agent\Models;

use AcMarche\Agent\Database\Factories\ProfileFactory;
use AcMarche\Hrm\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $last_name
 * @property string $first_name
 * @property list<string> $emails mailboxes ticked by hand before agent:sync-mailboxes, no longer read: see sharedMailboxes()
 * @property list<string|int|null>|null $supervisors HRM employee ids
 * @property string|null $location
 * @property string|null $notes
 * @property list<int> $modules
 * @property int|null $employee_id
 * @property string $uuid
 * @property string|null $username
 * @property bool $no_mail
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read Employee|null $employee
 * @property-read ProfileHardware|null $hardware
 * @property-read ProfilePhone|null $phone
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ExternalApplication> $externalApplications
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Folder> $folders
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Folder> $grantedFolders
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Folder> $suggestedFolders
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SharedMailbox> $sharedMailboxes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SharedMailbox> $grantedMailboxes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SharedMailbox> $suggestedMailboxes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SharedMailbox> $serviceMailboxes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, History> $histories
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Share> $shares
 */
#[Connection('maria-agent')]
#[Fillable([
    'last_name',
    'first_name',
    'emails',
    'supervisors',
    'location',
    'notes',
    'modules',
    'employee_id',
    'uuid',
    'username',
    'no_mail',
])]
#[UseFactory(ProfileFactory::class)]
final class Profile extends Model
{
    use HasFactory;

    public function fullName(): string
    {
        return $this->last_name.' '.$this->first_name;
    }

    /**
     * Supervisors are stored as HRM employee ids; unknown ids are shown as-is.
     *
     * @return list<string>
     */
    public function supervisorNames(): array
    {
        $ids = array_values(array_filter($this->supervisors ?? [], filled(...)));

        if ($ids === []) {
            return [];
        }

        $employees = Employee::query()->whereKey($ids)->get()->keyBy('id');

        return array_map(
            fn (string|int $id): string => ($employee = $employees->get((int) $id)) instanceof Employee
                ? mb_trim($employee->last_name.' '.$employee->first_name)
                : (string) $id,
            $ids,
        );
    }

    /**
     * @return BelongsTo<User>
     */
    public function user(): BelongsTo
    {
        $instance = (new User)->setConnection(config('database.default'));

        return $this->newBelongsTo(
            $instance->newQuery(),
            $this,
            'username',
            'username',
            'user',
        );
    }

    /**
     * @return BelongsTo<Employee>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasOne<ProfileHardware>
     */
    public function hardware(): HasOne
    {
        return $this->hasOne(ProfileHardware::class);
    }

    /**
     * @return HasOne<ProfilePhone>
     */
    public function phone(): HasOne
    {
        return $this->hasOne(ProfilePhone::class);
    }

    /**
     * @return BelongsToMany<ExternalApplication>
     */
    public function externalApplications(): BelongsToMany
    {
        return $this->belongsToMany(ExternalApplication::class, 'profile_external_application');
    }

    /**
     * Every folder linked to the profile: the Active Directory groups of the account, written by
     * agent:sync-folders (suggestion = false), and the folders an agent admin suggests adding
     * to the account (suggestion = true). A folder reached through nested groups holds, in via,
     * the ids of the folders the account is a direct member of that lead to it.
     *
     * @return BelongsToMany<Folder>
     */
    public function folders(): BelongsToMany
    {
        return $this->belongsToMany(Folder::class, 'profile_folder')
            ->withPivot('suggestion', 'via');
    }

    /**
     * @return BelongsToMany<Folder>
     */
    public function grantedFolders(): BelongsToMany
    {
        return $this->belongsToMany(Folder::class, 'profile_folder')
            ->withPivotValue('suggestion', false);
    }

    /**
     * @return BelongsToMany<Folder>
     */
    public function suggestedFolders(): BelongsToMany
    {
        return $this->belongsToMany(Folder::class, 'profile_folder')
            ->withPivotValue('suggestion', true);
    }

    /**
     * Replaces the suggestions with the given folders, skipping those the account already
     * has in Active Directory: they cannot be linked twice.
     *
     * @param  array<int, int|string>  $folderIds
     */
    public function syncSuggestedFolders(array $folderIds): void
    {
        $folderIds = array_values(array_diff(
            array_unique(array_map(intval(...), $folderIds)),
            $this->grantedFolders()->pluck('folders.id')->all(),
        ));

        $this->suggestedFolders()->sync($folderIds);
    }

    /**
     * Every shared mailbox linked to the profile: the mail lists of the directory its address
     * is a member of, written by agent:sync-mailboxes (suggestion = false), and the links
     * entered by hand (suggestion = true), which the sync never removes. On a list, such a link
     * is a suggestion; on a service mailbox, the only record of who uses it.
     *
     * @return BelongsToMany<SharedMailbox>
     */
    public function sharedMailboxes(): BelongsToMany
    {
        return $this->belongsToMany(SharedMailbox::class, 'profile_shared_mailbox')
            ->withPivot('suggestion');
    }

    /**
     * @return BelongsToMany<SharedMailbox>
     */
    public function grantedMailboxes(): BelongsToMany
    {
        return $this->belongsToMany(SharedMailbox::class, 'profile_shared_mailbox')
            ->withPivotValue('suggestion', false);
    }

    /**
     * @return BelongsToMany<SharedMailbox>
     */
    public function suggestedMailboxes(): BelongsToMany
    {
        return $this->manualMailboxes()->where('shared_mailboxes.is_service', false);
    }

    /**
     * @return BelongsToMany<SharedMailbox>
     */
    public function serviceMailboxes(): BelongsToMany
    {
        return $this->manualMailboxes()->where('shared_mailboxes.is_service', true);
    }

    /**
     * Replaces the suggested lists, skipping those the account already has in Active
     * Directory: they cannot be linked twice.
     *
     * @param  array<int, int|string>  $mailboxIds
     */
    public function syncSuggestedMailboxes(array $mailboxIds): void
    {
        $this->syncManualMailboxes($mailboxIds, isService: false);
    }

    /**
     * @param  array<int, int|string>  $mailboxIds
     */
    public function syncServiceMailboxes(array $mailboxIds): void
    {
        $this->syncManualMailboxes($mailboxIds, isService: true);
    }

    /**
     * @return HasMany<History>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(History::class);
    }

    /**
     * @return HasMany<Share>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(Share::class);
    }

    protected static function booted(): void
    {
        self::deleting(function (self $profile): void {
            $profile->histories()->delete();
            $profile->shares()->delete();
            $profile->hardware()->delete();
            $profile->phone()->delete();
            $profile->externalApplications()->detach();
            $profile->folders()->detach();
            $profile->sharedMailboxes()->detach();
        });
    }

    protected function casts(): array
    {
        return [
            'emails' => 'array',
            'supervisors' => 'array',
            'modules' => 'array',
            'no_mail' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<SharedMailbox>
     */
    private function manualMailboxes(): BelongsToMany
    {
        return $this->belongsToMany(SharedMailbox::class, 'profile_shared_mailbox')
            ->withPivotValue('suggestion', true);
    }

    /**
     * sync() ignores constraints on the mailboxes themselves, so the links of the other kind
     * are passed along to be kept.
     *
     * @param  array<int, int|string>  $mailboxIds
     */
    private function syncManualMailboxes(array $mailboxIds, bool $isService): void
    {
        $selected = SharedMailbox::query()
            ->whereKey(array_map(intval(...), $mailboxIds))
            ->where('is_service', $isService)
            ->whereNotIn('id', $this->grantedMailboxes()->pluck('shared_mailboxes.id'))
            ->pluck('id');
        $otherKind = $this->manualMailboxes()
            ->where('shared_mailboxes.is_service', ! $isService)
            ->pluck('shared_mailboxes.id');

        $this->manualMailboxes()->sync($selected->merge($otherKind)->all());
    }
}
