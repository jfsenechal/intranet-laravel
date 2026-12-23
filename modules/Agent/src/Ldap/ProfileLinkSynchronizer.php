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
     * @param  array<string, string>  $memberKeysByUsername  lowercase username => key of the account in $idsByMember
     * @param  array<string, list<int>>  $idsByMember
     * @param  Closure(string): void  $log
     * @return int the number of profiles changed
     */
    public static function sync(
        string $relation,
        string $grantedRelation,
        array $memberKeysByUsername,
        array $idsByMember,
        bool $dryRun,
        Closure $log,
    ): int {
        $changed = 0;

        Profile::query()
            ->with($relation.':id')
            ->select(['id', 'username'])
            ->chunkById(200, function (EloquentCollection $profiles) use ($relation, $grantedRelation, $memberKeysByUsername, $idsByMember, $dryRun, $log, &$changed): void {
                foreach ($profiles as $profile) {
                    $memberKey = filled($profile->username)
                        ? ($memberKeysByUsername[mb_strtolower($profile->username)] ?? null)
                        : null;

                    $expected = array_values(array_unique($memberKey !== null ? ($idsByMember[$memberKey] ?? []) : []));
                    [$suggestedLinks, $grantedLinks] = $profile->getRelation($relation)
                        ->partition(fn (Model $linked): bool => (bool) $linked->pivot->suggestion);
                    $granted = $grantedLinks->modelKeys();
                    $suggested = $suggestedLinks->modelKeys();

                    $attached = array_diff($expected, $granted, $suggested);
                    $confirmed = array_values(array_intersect($expected, $suggested));
                    $detached = array_diff($granted, $expected);
                    if ($attached === [] && $confirmed === [] && $detached === []) {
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

                    $profile->{$grantedRelation}()->sync($expected);
                }
            });

        return $changed;
    }
}
