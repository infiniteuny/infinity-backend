<?php

namespace App\Jobs;

use App\Services\OutlineService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class DeleteDocsGroup implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 900;

    /**
     * Create a new job instance.
     *
     * @param  string[]|null  $sharedGroupIds
     * @param  string[]  $fallbackMemberEmails
     */
    public function __construct(
        public string $docsGroupId,
        public ?string $groupId = null,
        public ?array $sharedGroupIds = null,
        public array $fallbackMemberEmails = [],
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
        $groupId = is_string($this->groupId) ? trim($this->groupId) : '';

        return $groupId !== '' ? "group:{$groupId}" : $this->docsGroupId;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        $groupId = is_string($this->groupId) ? trim($this->groupId) : '';
        $lockKey = $groupId !== ''
            ? "docs-group:{$groupId}"
            : "docs-group-delete:{$this->docsGroupId}";

        return [
            (new WithoutOverlapping($lockKey))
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

        $outlineService->deleteGroup(
            docsGroupId: $this->docsGroupId,
            sharedGroupIds: $this->sharedGroupIds,
            fallbackMemberEmails: $this->fallbackMemberEmails,
        );
    }
}
