<?php

namespace App\Services;

use App\Models\Group;

interface OutlineService
{
    public function isConfigured(): bool;

    /**
     * @param  string[]|null  $docsParentIds
     * @param  string[]|null  $docsRemoveParentIds
     */
    public function syncGroup(
        Group $group,
        ?string $docsGroupId = null,
        ?array $docsParentIds = null,
        ?array $docsRemoveParentIds = null,
        bool $suppressInviteEmail = false,
        bool &$groupRecreated = false,
    ): string;

    /**
     * @param  string[]|null  $sharedGroupIds
     * @param  string[]  $fallbackMemberEmails
     */
    public function deleteGroup(
        string $docsGroupId,
        ?array $sharedGroupIds = null,
        array $fallbackMemberEmails = [],
    ): void;

    /**
     * @param  string[]  $readOnlyGroupIds
     */
    public function syncCollection(
        string $name,
        string $owningGroupId,
        ?string $docsCollectionId = null,
        array $readOnlyGroupIds = [],
        bool &$owningGroupFound = true,
    ): string;
}
