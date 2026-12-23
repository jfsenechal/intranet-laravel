<?php

declare(strict_types=1);

namespace AcMarche\Agent\Ldap;

/**
 * Resolves who is in the synced groups of the directory. Groups and members are identified by
 * the same kind of key: the DN for the shared folders, the mail address for the mailboxes.
 */
final class GroupMembership
{
    /**
     * Member => ids of the groups it reaches. A member of a group that is itself a member of
     * another synced group reaches both. A nested group that is not synced is not followed.
     *
     * @param  array<string, int|null>  $idsByGroup
     * @param  array<string, list<string>>  $membersByGroup
     * @return array<string, list<int>>
     */
    public static function idsByMember(array $idsByGroup, array $membersByGroup): array
    {
        $idsByMember = [];

        foreach ($idsByGroup as $group => $id) {
            if ($id === null) {
                continue;
            }

            foreach (self::expandMembers($group, $membersByGroup, []) as $member) {
                $idsByMember[$member][] = $id;
            }
        }

        return $idsByMember;
    }

    /**
     * The members of a group that are not synced groups themselves, nested groups expanded.
     *
     * @param  array<string, list<string>>  $membersByGroup
     * @param  array<string, true>  $visited  guards against groups nested in a loop
     * @return list<string>
     */
    private static function expandMembers(string $group, array $membersByGroup, array $visited): array
    {
        $visited[$group] = true;
        $members = [];

        foreach ($membersByGroup[$group] ?? [] as $member) {
            if (! array_key_exists($member, $membersByGroup)) {
                $members[] = $member;
            } elseif (! isset($visited[$member])) {
                array_push($members, ...self::expandMembers($member, $membersByGroup, $visited));
            }
        }

        return array_values(array_unique($members));
    }
}
