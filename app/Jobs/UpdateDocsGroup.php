<?php

namespace App\Jobs;

use App\Models\CoreTeam;
use App\Models\Group;
use App\Models\GroupIntegration;
use App\Services\OutlineService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

class UpdateDocsGroup implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 900;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Group $group,
        /** @var string[]|null */
        public ?array $docsParentIds = null,
        /** @var string[]|null */
        public ?array $docsRemoveParentIds = null,
        public bool $suppressInviteEmail = false,
        public bool $syncCollectionAfter = false,
    ) {}

    /**
     * The maximum number of unhandled exceptions to allow before failing.
     */
    public int $maxExceptions = 5;

    /**
     * The number of seconds to wait before retrying an exception.
     */
    public int $backoff = 10;

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return $this->group->id;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("docs-group:{$this->group->id}"))
                ->shared()
                ->releaseAfter(15)
                ->expireAfter(240),
        ];
    }

    /**
     * Execute the job.
     */
    public function handle(OutlineService $outlineService): void
    {
        if (! $outlineService->isConfigured()) {
            return;
        }

        $syncedAt = now();
        $group = Group::find($this->group->id);

        if (! $group) {
            return;
        }

        $this->group = $group;

        $integration = GroupIntegration::where('group_id', $group->id)->first();
        $docsGroupId = is_string($integration?->docs_group_id) ? trim($integration->docs_group_id) : '';

        if ($docsGroupId === '') {
            CreateDocsGroup::dispatch(
                $group,
                $this->docsParentIds,
                $this->docsRemoveParentIds,
                $this->suppressInviteEmail,
                $this->syncCollectionAfter,
            );

            return;
        }

        $groupRecreated = false;
        $docsGroupId = $outlineService->syncGroup(
            group: $group,
            docsGroupId: $docsGroupId,
            docsParentIds: $this->docsParentIds,
            docsRemoveParentIds: $this->docsRemoveParentIds,
            suppressInviteEmail: $this->suppressInviteEmail,
            groupRecreated: $groupRecreated,
        );

        $needsCreateCollection = false;
        $needsUpdateCollection = false;

        DB::transaction(function () use ($group, $docsGroupId, $groupRecreated, $syncedAt, &$needsCreateCollection, &$needsUpdateCollection) {
            if (! Group::whereKey($group->id)->exists()) {
                return;
            }

            $fresh = GroupIntegration::where('group_id', $group->id)
                ->lockForUpdate()
                ->first() ?? new GroupIntegration(['group_id' => $group->id]);

            if ($groupRecreated || ($fresh->exists && $fresh->docs_group_id !== $docsGroupId)) {
                $fresh->docs_collection_last_synced_at = null;
            }

            $fresh->docs_group_id = $docsGroupId;
            $fresh->docs_group_last_synced_at = $syncedAt;
            $fresh->save();

            $needsCreateCollection = is_null($fresh->docs_collection_id);
            $needsUpdateCollection = ! $needsCreateCollection && is_null($fresh->docs_collection_last_synced_at);
        });

        if ($this->syncCollectionAfter && ($needsCreateCollection || $needsUpdateCollection)) {
            $coreTeam = CoreTeam::where('group_id', $group->id)->first(['id', 'year']);

            if ($coreTeam) {
                $collectionName = 'Core Team '.$coreTeam->year;
                $readOnlyGroupIds = array_values(array_filter(array_map(
                    fn ($id) => is_string($id) ? trim($id) : '',
                    [
                        config('services.outline.core_team_group_id'),
                        config('services.outline.xcore_team_group_id'),
                    ],
                )));

                if ($needsCreateCollection) {
                    CreateDocsCollection::dispatch($group, $collectionName, $readOnlyGroupIds);
                } else {
                    UpdateDocsCollection::dispatch($group, $collectionName, $readOnlyGroupIds);
                }
            }
        }
    }
}
