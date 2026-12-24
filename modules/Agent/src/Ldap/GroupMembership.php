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
     * Member => id of every group it reaches => ids of the groups it is a direct member of
     * that lead there through nesting, sorted; empty when it is a direct member of the group.
     * A member of a group that is itself a member of another synced group reaches both. A
     * nested group that is not synced is not followed.
     *
     * @param  array<string, int|null>  $idsByGroup
     * @param  array<string, list<string>>  $membersByGroup
     * @return array<string, array<int, list<int>>>
     */
    public static function viaByMember(array $idsByGroup, array $membersByGroup): array
    {
        $directGroupsByMember = [];
        $parentsByGroup = [];

        foreach ($membersByGroup as $group => $members) {
            foreach ($members as $member) {
                if (array_key_exists($member, $membersByGroup)) {
                    $parentsByGroup[$member][] = $group;
                } else {
                    $directGroupsByMember[$member][] = $group;
                }
            }
        }

        $viaByMember = [];

        foreach ($directGroupsByMember as $member => $directGroups) {
            $directGroups = array_values(array_unique($directGroups));
            $via = [];

            foreach ($directGroups as $directGroup) {
                $directId = $idsByGroup[$directGroup] ?? null;
                if ($directId !== null) {
                    $via[$directId] ??= [];
                }

                foreach (self::ancestors($directGroup, $parentsByGroup) as $ancestor) {
                    $ancestorId = $idsByGroup[$ancestor] ?? null;
                    if ($ancestorId === null || in_array($ancestor, $directGroups, true)) {
                        continue;
                    }

                    $via[$ancestorId] ??= [];
                    if ($directId !== null) {
                        $via[$ancestorId][] = $directId;
                    }
                }
            }

            if ($via === []) {
                continue;
            }

            foreach ($via as $id => $ids) {
                $ids = array_values(array_unique($ids));
                sort($ids);
                $via[$id] = $ids;
            }

            $viaByMember[$member] = $via;
        }

        return $viaByMember;
    }

    /**
     * The synced groups a group is nested in, directly or not, itself excluded.
     *
     * @param  array<string, list<string>>  $parentsByGroup
     * @return list<string>
     */
    private static function ancestors(string $group, array $parentsByGroup): array
    {
        $visited = [$group => true];
        $pending = [$group];
        $ancestors = [];

        while ($pending !== []) {
            foreach ($parentsByGroup[array_pop($pending)] ?? [] as $parent) {
                if (! isset($visited[$parent])) {
                    $visited[$parent] = true;
                    $ancestors[] = $parent;
                    $pending[] = $parent;
                }
            }
        }

        return $ancestors;
    }
}
