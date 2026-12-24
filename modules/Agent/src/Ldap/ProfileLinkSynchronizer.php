<?php

declare(strict_types=1);

namespace AcMarche\Agent\Ldap;

use AcMarche\Agent\Models\Profile;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

/**
 * Sets the links of every profile to what its account has in the directory. A link an agent
 * admin suggested (suggestion = true) is kept until the account has it, then it becomes a
 * regular link (suggestion = false).
 */
final class ProfileLinkSynchronizer
{
    /**
     * A profile without username, or whose account is gone from the directory, has no link
     * from the directory: only its suggestions are kept.
     *
     * @param  string  $relation  every link of the profile, with the suggestion pivot value
     * @param  string  $grantedRelation  the links that are not suggestions
     * @param  array<string, string>  $memberKeysByUsername  lowercase username => key of the account in $viaByMember
     * @param  array<string, array<int, list<int>>>  $viaByMember  see GroupMembership::viaByMember()
     * @param  bool  $storeVia  writes the groups a link comes through in the via pivot column
     * @param  Closure(string): void  $log
     * @return int the number of profiles changed
     */
    public static function sync(
        string $relation,
        string $grantedRelation,
        array $memberKeysByUsername,
        array $viaByMember,
        bool $dryRun,
        Closure $log,
        bool $storeVia = false,
    ): int {
        $changed = 0;

        Profile::query()
            ->with($relation.':id')
            ->select(['id', 'username'])
            ->chunkById(200, function (EloquentCollection $profiles) use ($relation, $grantedRelation, $memberKeysByUsername, $viaByMember, $dryRun, $log, $storeVia, &$changed): void {
                foreach ($profiles as $profile) {
                    $memberKey = filled($profile->username)
                        ? ($memberKeysByUsername[mb_strtolower($profile->username)] ?? null)
                        : null;

                    $expectedVia = $memberKey !== null ? ($viaByMember[$memberKey] ?? []) : [];
                    $expected = array_keys($expectedVia);
                    [$suggestedLinks, $grantedLinks] = $profile->getRelation($relation)
                        ->partition(fn (Model $linked): bool => (bool) $linked->pivot->suggestion);
                    $granted = $grantedLinks->modelKeys();
                    $suggested = $suggestedLinks->modelKeys();

                    $attached = array_diff($expected, $granted, $suggested);
                    $confirmed = array_values(array_intersect($expected, $suggested));
                    $detached = array_diff($granted, $expected);
                    $viaChanged = $storeVia && $grantedLinks->contains(
                        fn (Model $linked): bool => isset($expectedVia[$linked->getKey()])
                            && self::decodeVia($linked->pivot->via) !== $expectedVia[$linked->getKey()],
                    );
                    if ($attached === [] && $confirmed === [] && $detached === [] && ! $viaChanged) {
                        continue;
                    }

                    $log('Profile '.($profile->username ?? '#'.$profile->id)
                        .': +'.count($attached).' -'.count($detached).' suggestions granted '.count($confirmed));
                    $changed++;

                    if ($dryRun) {
                        continue;
                    }

                    if ($confirmed !== []) {
                        $profile->{$relation}()->updateExistingPivot($confirmed, ['suggestion' => false]);
                    }

                    $profile->{$grantedRelation}()->sync($storeVia
                        ? array_map(fn (array $via): array => ['via' => $via === [] ? null : json_encode($via)], $expectedVia)
                        : $expected);
                }
            });

        return $changed;
    }

    /**
     * @return list<int> the ids held in a via pivot value, empty for a direct membership
     */
    public static function decodeVia(mixed $via): array
    {
        if (blank($via)) {
            return [];
        }

        $ids = is_array($via) ? $via : json_decode((string) $via, true);

        return is_array($ids) ? array_values(array_map(intval(...), $ids)) : [];
    }
}
