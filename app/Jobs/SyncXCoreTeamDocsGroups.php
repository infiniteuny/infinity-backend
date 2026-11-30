<?php

namespace App\Jobs;

use App\Models\CoreTeam;
use App\Models\Group;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SyncXCoreTeamDocsGroups implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 1800;

    public int $tries = 3;

    public int $backoff = 10;

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('sync-xcore-team-docs-groups'))
                ->shared()
                ->releaseAfter(10)
                ->expireAfter(240),
        ];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $coreTeams = CoreTeam::with('group.integration')->where('is_active', false)->get();
        $sharedGroupUpdatedAt = Group::where('name', 'Ex Core Team')->first(['updated_at'])?->updated_at;
        $xcoreTeamParentId = config('services.outline.xcore_team_group_id');
        $coreTeamParentId = config('services.outline.core_team_group_id');
        $docsParentIds = is_string($xcoreTeamParentId) && trim($xcoreTeamParentId) !== '' ? [trim($xcoreTeamParentId)] : [];
        $docsRemoveParentIds = is_string($coreTeamParentId) && trim($coreTeamParentId) !== '' ? [trim($coreTeamParentId)] : [];

        /** @var array<string, Group> $candidateGroups */
        $candidateGroups = [];

        foreach ($coreTeams as $coreTeam) {
            $group = $coreTeam->group;

            if (! $group) {
                continue;
            }

            $docsGroupId = is_string($group->integration?->docs_group_id) ? trim($group->integration->docs_group_id) : '';
            $lastSyncedAt = $group->integration?->docs_group_last_synced_at;

            if ($docsGroupId === '' || is_null($lastSyncedAt)) {
                CreateDocsGroup::dispatch($group, $docsParentIds, $docsRemoveParentIds, syncCollectionAfter: true);
            } elseif (
                $lastSyncedAt->lt($group->updated_at)
                || $lastSyncedAt->lt($coreTeam->updated_at)
                || ($sharedGroupUpdatedAt !== null && $lastSyncedAt->lt($sharedGroupUpdatedAt))
            ) {
                UpdateDocsGroup::dispatch($group, $docsParentIds, $docsRemoveParentIds, syncCollectionAfter: true);
            } else {
                $candidateGroups[$group->id] = $group;
            }
        }

        if ($candidateGroups === []) {
            return;
        }

        $userGroupsTable = config('permission.table_names.model_has_roles', 'user_groups');
        $pivotRoleKey = config('permission.column_names.role_pivot_key') ?: 'group_id';
        $pivotUserKey = config('permission.column_names.model_morph_key', 'user_id');

        $maxUserUpdatedByGroup = DB::table($userGroupsTable)
            ->join('users', 'users.id', '=', "{$userGroupsTable}.{$pivotUserKey}")
            ->whereIn("{$userGroupsTable}.{$pivotRoleKey}", array_keys($candidateGroups))
            ->groupBy("{$userGroupsTable}.{$pivotRoleKey}")
            ->selectRaw("{$userGroupsTable}.{$pivotRoleKey} as group_id, MAX(users.updated_at) as max_updated_at")
            ->pluck('max_updated_at', 'group_id');

        foreach ($candidateGroups as $groupId => $group) {
            $maxRaw = $maxUserUpdatedByGroup[$groupId] ?? null;

            if (
                is_string($maxRaw)
                && $maxRaw !== ''
                && $group->integration?->docs_group_last_synced_at?->lt(Carbon::parse($maxRaw))
            ) {
                UpdateDocsGroup::dispatch($group, $docsParentIds, $docsRemoveParentIds, syncCollectionAfter: true);
            }
        }
    }
}
