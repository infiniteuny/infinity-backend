<?php

namespace App\Jobs;

use App\Models\Group;
use App\Models\GroupIntegration;
use App\Services\OutlineService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

class UpdateDocsCollection implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 900;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Group $group,
        public string $collectionName,
        /** @var string[] */
        public array $readOnlyGroupIds = [],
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
            (new WithoutOverlapping("docs-collection:{$this->group->id}"))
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
        $owningGroupId = is_string($integration?->docs_group_id) ? trim($integration->docs_group_id) : '';

        if ($owningGroupId === '') {
            return;
        }

        $docsCollectionId = is_string($integration?->docs_collection_id) ? trim($integration->docs_collection_id) : '';

        if ($docsCollectionId === '') {
            CreateDocsCollection::dispatch($group, $this->collectionName, $this->readOnlyGroupIds);

            return;
        }

        $owningGroupFound = true;
        $docsCollectionId = $outlineService->syncCollection(
            name: $this->collectionName,
            owningGroupId: $owningGroupId,
            docsCollectionId: $docsCollectionId,
            readOnlyGroupIds: $this->readOnlyGroupIds,
            owningGroupFound: $owningGroupFound,
        );

        DB::transaction(function () use ($group, $docsCollectionId, $owningGroupId, $owningGroupFound, $syncedAt) {
            $fresh = GroupIntegration::where('group_id', $group->id)
                ->lockForUpdate()
                ->first();

            if (! $fresh) {
                return;
            }

            $fresh->docs_collection_id = $docsCollectionId;

            if (! $owningGroupFound) {
                $fresh->docs_collection_last_synced_at = null;

                if ($fresh->docs_group_id === $owningGroupId) {
                    $fresh->docs_group_id = null;
                    $fresh->docs_group_last_synced_at = null;
                }
            } else {
                $fresh->docs_collection_last_synced_at = $fresh->docs_group_id === $owningGroupId ? $syncedAt : null;
            }

            $fresh->save();
        });
    }
}
