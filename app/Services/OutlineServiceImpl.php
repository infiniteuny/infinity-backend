<?php

namespace App\Services;

use App\Data\Outline\Collection as OutlineCollection;
use App\Data\Outline\CollectionGroupMembership;
use App\Data\Outline\Group as OutlineGroup;
use App\Data\Outline\Invite;
use App\Data\Outline\User as OutlineUser;
use App\Enums\OutlineGroupPermission;
use App\Enums\OutlinePermission;
use App\Enums\OutlineUserRole;
use App\Models\CoreTeam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Spatie\LaravelData\Optional;

class OutlineServiceImpl implements OutlineService
{
    private const PAGE_LIMIT = 100;

    private const INVITE_BATCH_SIZE = 20;

    public function isConfigured(): bool
    {
        return trim((string) config('services.outline.base_url', '')) !== ''
            && trim((string) config('services.outline.token', '')) !== '';
    }

    public function syncGroup(
        Group $group,
        ?string $docsGroupId = null,
        ?array $docsParentIds = null,
        ?array $docsRemoveParentIds = null,
        bool $suppressInviteEmail = false,
        bool &$groupRecreated = false,
    ): string {
        $groupRecreated = false;
        $resolvedGroupId = is_string($docsGroupId) ? trim($docsGroupId) : '';

        if ($resolvedGroupId === '') {
            $outlineGroup = $this->findOrCreateGroup($group->name);
            $resolvedGroupId = $this->requireRemoteId($outlineGroup->id, 'group');
        } else {
            try {
                $this->updateGroup($resolvedGroupId, new OutlineGroup(
                    id: Optional::create(),
                    name: $group->name,
                    description: Optional::create(),
                    icon: Optional::create(),
                    color: Optional::create(),
                    externalId: Optional::create(),
                    memberCount: Optional::create(),
                ));
            } catch (RequestException $exception) {
                if ($exception->response?->status() !== 404) {
                    throw $exception;
                }

                $recreatedGroup = $this->findOrCreateGroup($group->name);
                $resolvedGroupId = $this->requireRemoteId($recreatedGroup->id, 'group');
                $groupRecreated = true;
            }
        }

        $this->syncGroupUsers(
            $group,
            $resolvedGroupId,
            $docsParentIds,
            $docsRemoveParentIds,
            $suppressInviteEmail,
        );

        return $resolvedGroupId;
    }

    public function deleteGroup(
        string $docsGroupId,
        ?array $sharedGroupIds = null,
        array $fallbackMemberEmails = [],
    ): void {
        $targetDocsGroupId = trim($docsGroupId);

        if ($targetDocsGroupId === '') {
            return;
        }

        $normalizedSharedGroupIds = $this->normalizeGroupIdList($sharedGroupIds);
        $groupExists = true;

        if ($normalizedSharedGroupIds !== []) {
            $groupMembers = $this->fetchGroupMembers($targetDocsGroupId, $groupExists);
            $this->reconcileDeletedGroupSharedGroups($groupMembers, $normalizedSharedGroupIds, $fallbackMemberEmails);
        }

        if ($groupExists) {
            try {
                $this->deleteRemoteGroup($targetDocsGroupId);
            } catch (RequestException $exception) {
                if ($exception->response?->status() !== 404) {
                    throw $exception;
                }
            }
        }
    }

    public function syncCollection(
        string $name,
        string $owningGroupId,
        ?string $docsCollectionId = null,
        array $readOnlyGroupIds = [],
        bool &$owningGroupFound = true,
    ): string {
        $resolvedOwningGroupId = $this->requireRemoteId($owningGroupId, 'group');
        $resolvedCollectionId = is_string($docsCollectionId) ? trim($docsCollectionId) : '';

        if ($resolvedCollectionId === '') {
            $collection = $this->findOrCreateCollection($name);
            $resolvedCollectionId = $this->requireRemoteId($collection->id, 'collection');
        } else {
            try {
                $updated = $this->updateCollection($resolvedCollectionId, new OutlineCollection(
                    id: Optional::create(),
                    name: $name,
                    description: Optional::create(),
                    permission: null,
                    icon: Optional::create(),
                    color: Optional::create(),
                    sharing: Optional::create(),
                    url: Optional::create(),
                    urlId: Optional::create(),
                ));
                $resolvedCollectionId = $this->requireRemoteId($updated->id, 'collection');
            } catch (RequestException $exception) {
                if ($exception->response?->status() !== 404) {
                    throw $exception;
                }

                $recreated = $this->findOrCreateCollection($name);
                $resolvedCollectionId = $this->requireRemoteId($recreated->id, 'collection');
            }
        }

        $owningGroupFound = $this->syncCollectionGroups($resolvedCollectionId, $resolvedOwningGroupId, $readOnlyGroupIds);

        return $resolvedCollectionId;
    }

    private function findOrCreateGroup(string $name): OutlineGroup
    {
        $offset = 0;

        do {
            $groups = $this->listGroups([
                'query' => $name,
                'limit' => self::PAGE_LIMIT,
                'offset' => $offset,
            ]);

            $existing = $groups->first(
                fn (OutlineGroup $group) => is_string($group->name) && $group->name === $name
            );

            if ($existing !== null) {
                $this->requireRemoteId($existing->id, 'group');

                return $existing;
            }

            $offset += self::PAGE_LIMIT;
        } while ($groups->count() === self::PAGE_LIMIT);

        $created = $this->createGroup(new OutlineGroup(
            id: Optional::create(),
            name: $name,
            description: Optional::create(),
            icon: Optional::create(),
            color: Optional::create(),
            externalId: Optional::create(),
            memberCount: Optional::create(),
        ));

        $this->requireRemoteId($created->id, 'group');

        return $created;
    }

    /**
     * @param  string[]|null  $docsParentIds
     * @param  string[]|null  $docsRemoveParentIds
     */
    private function syncGroupUsers(
        Group $group,
        string $docsGroupId,
        ?array $docsParentIds,
        ?array $docsRemoveParentIds,
        bool $suppressInviteEmail,
    ): void {
        $users = $group->users()
            ->select(['users.id', 'users.name', 'users.email_address'])
            ->with(['coreTeams:id,is_active'])
            ->get();

        $usersWithEmail = $users
            ->filter(
                fn (User $user) => is_string($user->email_address)
                    && filter_var(trim($user->email_address), FILTER_VALIDATE_EMAIL) !== false
            )
            ->values();

        /** @var array<string, OutlineUser> $outlineUsersByEmail */
        $outlineUsersByEmail = [];

        foreach ($usersWithEmail->map(fn (User $u) => strtolower(trim($u->email_address)))->unique()->chunk(self::PAGE_LIMIT) as $emailChunk) {
            $foundUsers = $this->listUsers([
                'emails' => $emailChunk->values()->all(),
                'filter' => 'all',
                'limit' => self::PAGE_LIMIT,
            ]);

            foreach ($foundUsers as $foundUser) {
                if (is_string($foundUser->email)) {
                    $outlineUsersByEmail[strtolower(trim($foundUser->email))] = $foundUser;
                }
            }
        }

        $missingInvites = [];
        $missingUsers = [];

        foreach ($usersWithEmail as $user) {
            $emailKey = strtolower(trim($user->email_address));

            if (! isset($outlineUsersByEmail[$emailKey]) && ! isset($missingInvites[$emailKey])) {
                $missingInvites[$emailKey] = Invite::fromModel($user, OutlineUserRole::VIEWER);
                $missingUsers[$emailKey] = $user;
            }
        }

        $freshlyInvitedEmails = [];

        foreach (array_chunk(array_values($missingInvites), self::INVITE_BATCH_SIZE) as $inviteChunk) {
            $invitedUsers = $this->inviteUsers($inviteChunk, $suppressInviteEmail);

            foreach ($invitedUsers as $invitedUser) {
                if (is_string($invitedUser->email)) {
                    $invitedEmailKey = strtolower(trim($invitedUser->email));
                    $outlineUsersByEmail[$invitedEmailKey] = $invitedUser;
                    $freshlyInvitedEmails[$invitedEmailKey] = true;
                }
            }
        }

        foreach ($missingUsers as $emailKey => $missingUser) {
            if (! isset($outlineUsersByEmail[$emailKey])) {
                $fallback = $this->listUsers([
                    'emails' => [$emailKey],
                    'filter' => 'all',
                    'limit' => 1,
                ])->first();

                if ($fallback === null) {
                    throw new RuntimeException("Unable to resolve Outline user for email [{$missingUser->email_address}].");
                }

                $outlineUsersByEmail[$emailKey] = $fallback;
            }
        }

        $parentIdsToAdd = $this->normalizeGroupIdList($docsParentIds);
        $parentIdsToRemove = $this->normalizeGroupIdList($docsRemoveParentIds);
        $sharedGroupIds = array_values(array_unique(array_merge($parentIdsToAdd, $parentIdsToRemove)));
        [$coreTeamGroupId, $xcoreTeamGroupId] = $this->configuredSharedOutlineGroupIds();

        $existingCohortMembers = $this->fetchGroupMembers($docsGroupId);
        $initialCohortMembers = $existingCohortMembers;

        /** @var array<string, array<string, true>> $existingSharedMemberIds */
        $existingSharedMemberIds = [];
        foreach ($sharedGroupIds as $sharedGroupId) {
            $sharedExists = true;
            $members = $this->fetchGroupMembers($sharedGroupId, $sharedExists);
            if ($sharedExists) {
                $existingSharedMemberIds[$sharedGroupId] = array_fill_keys(array_keys($members), true);
            }
        }

        $desiredOutlineUserIds = [];
        $reconciledUserIds = [];

        foreach ($usersWithEmail as $user) {
            $emailKey = strtolower(trim($user->email_address));
            $outlineUser = $outlineUsersByEmail[$emailKey];
            $outlineUserId = $this->requireRemoteId($outlineUser->id, 'user');
            $desiredOutlineUserIds[$outlineUserId] = true;

            if (! isset($reconciledUserIds[$outlineUserId])) {
                if (! isset($freshlyInvitedEmails[$emailKey])) {
                    $outlineUser = $this->reconcileOutlineUser($user, $outlineUser, $outlineUserId);
                } else {
                    $outlineUser = $this->ensureBaseViewerRole($outlineUserId, $outlineUser);
                }

                $outlineUsersByEmail[$emailKey] = $outlineUser;
                $reconciledUserIds[$outlineUserId] = true;
            }

            if (! isset($existingCohortMembers[$outlineUserId])) {
                $this->addUserToGroup($docsGroupId, $outlineUserId);
                $existingCohortMembers[$outlineUserId] = $outlineUser;
            }

            foreach ($parentIdsToAdd as $parentId) {
                if (
                    array_key_exists($parentId, $existingSharedMemberIds)
                    && $this->shouldUserBelongToSharedGroup(
                        $user,
                        $parentId,
                        default: true,
                        coreTeamGroupId: $coreTeamGroupId,
                        xcoreTeamGroupId: $xcoreTeamGroupId,
                    )
                    && ! isset($existingSharedMemberIds[$parentId][$outlineUserId])
                ) {
                    $this->addUserToGroup($parentId, $outlineUserId);
                    $existingSharedMemberIds[$parentId][$outlineUserId] = true;
                }
            }

            foreach ($parentIdsToRemove as $removeParentId) {
                if (
                    array_key_exists($removeParentId, $existingSharedMemberIds)
                    && ! $this->shouldUserBelongToSharedGroup(
                        $user,
                        $removeParentId,
                        default: false,
                        coreTeamGroupId: $coreTeamGroupId,
                        xcoreTeamGroupId: $xcoreTeamGroupId,
                    )
                    && isset($existingSharedMemberIds[$removeParentId][$outlineUserId])
                ) {
                    $this->removeUserFromGroupSafely($removeParentId, $outlineUserId);
                    unset($existingSharedMemberIds[$removeParentId][$outlineUserId]);
                }
            }
        }

        /** @var array<string, OutlineUser> $staleMembers */
        $staleMembers = [];
        foreach ($initialCohortMembers as $memberId => $member) {
            if (! isset($desiredOutlineUserIds[$memberId])) {
                $staleMembers[$memberId] = $member;
            }
        }

        foreach ($staleMembers as $staleMemberId => $staleMember) {
            $this->removeUserFromGroupSafely($docsGroupId, $staleMemberId);
            $staleMembers[$staleMemberId] = $this->ensureBaseViewerRole(
                $staleMemberId,
                $staleMember,
                ignoreNotFound: true,
            );
        }

        if ($staleMembers !== [] && $existingSharedMemberIds !== []) {
            $this->reconcileRemovedMembersSharedGroups(
                $staleMembers,
                $existingSharedMemberIds,
                $coreTeamGroupId,
                $xcoreTeamGroupId,
            );
        }
    }

    private function reconcileOutlineUser(
        User $user,
        OutlineUser $outlineUser,
        string $outlineUserId,
    ): OutlineUser {
        $desiredName = trim((string) $user->name);
        $currentName = is_string($outlineUser->name) ? trim($outlineUser->name) : null;

        if ($desiredName !== '' && $currentName !== null && $currentName !== $desiredName) {
            $updatedUser = $this->updateUser($outlineUserId, new OutlineUser(
                id: Optional::create(),
                name: $desiredName,
                email: Optional::create(),
                role: Optional::create(),
                isSuspended: Optional::create(),
                avatarUrl: Optional::create(),
            ));
            $outlineUser = $this->mergeOutlineUser($outlineUser, $updatedUser);
        }

        return $this->ensureBaseViewerRole($outlineUserId, $outlineUser);
    }

    private function ensureBaseViewerRole(
        string $outlineUserId,
        OutlineUser $outlineUser,
        bool $ignoreNotFound = false,
    ): OutlineUser {
        $currentRole = is_string($outlineUser->role) ? strtolower(trim($outlineUser->role)) : null;

        if (
            $currentRole === null
            || $currentRole === ''
            || $currentRole === OutlineUserRole::VIEWER->value
            || $currentRole === OutlineUserRole::ADMIN->value
            || $outlineUser->isSuspended === true
        ) {
            return $outlineUser;
        }

        try {
            $updatedUser = $this->updateUserRole($outlineUserId, OutlineUserRole::VIEWER);

            return $this->mergeOutlineUser($outlineUser, $updatedUser);
        } catch (RequestException $exception) {
            $status = $exception->response?->status();

            if ($ignoreNotFound && $status === 404) {
                return $outlineUser;
            }

            $message = strtolower((string) $exception->response?->json('message', ''));

            if (
                $status === 400
                && (
                    str_contains($message, 'already in that role')
                    || str_contains($message, 'cannot change your own role')
                )
            ) {
                return $outlineUser;
            }

            throw $exception;
        }
    }

    private function mergeOutlineUser(OutlineUser $current, OutlineUser $updated): OutlineUser
    {
        return new OutlineUser(
            id: $updated->id instanceof Optional ? $current->id : $updated->id,
            name: $updated->name instanceof Optional ? $current->name : $updated->name,
            email: $updated->email instanceof Optional ? $current->email : $updated->email,
            role: $updated->role instanceof Optional ? $current->role : $updated->role,
            isSuspended: $updated->isSuspended instanceof Optional ? $current->isSuspended : $updated->isSuspended,
            avatarUrl: $updated->avatarUrl instanceof Optional ? $current->avatarUrl : $updated->avatarUrl,
        );
    }

    /**
     * @return array<string, OutlineUser>
     */
    private function fetchGroupMembers(string $outlineGroupId, bool &$groupExists = true): array
    {
        $members = [];
        $offset = 0;

        try {
            do {
                $batch = $this->listGroupMembers($outlineGroupId, [
                    'limit' => self::PAGE_LIMIT,
                    'offset' => $offset,
                ]);

                foreach ($batch as $member) {
                    if (is_string($member->id) && trim($member->id) !== '') {
                        $members[trim($member->id)] = $member;
                    }
                }

                $offset += self::PAGE_LIMIT;
            } while ($batch->count() === self::PAGE_LIMIT);
        } catch (RequestException $exception) {
            if ($exception->response?->status() !== 404) {
                throw $exception;
            }

            $groupExists = false;
        }

        return $members;
    }

    private function removeUserFromGroupSafely(string $groupId, string $userId): void
    {
        try {
            $this->removeUserFromGroup($groupId, $userId);
        } catch (RequestException $exception) {
            if ($exception->response?->status() !== 404) {
                throw $exception;
            }
        }
    }

    private function shouldUserBelongToSharedGroup(
        ?User $user,
        string $outlineGroupId,
        bool $default = false,
        ?string $coreTeamGroupId = null,
        ?string $xcoreTeamGroupId = null,
    ): bool {
        if ($user === null) {
            return false;
        }

        if ($coreTeamGroupId === null || $xcoreTeamGroupId === null) {
            [$coreTeamGroupId, $xcoreTeamGroupId] = $this->configuredSharedOutlineGroupIds();
        }

        if ($coreTeamGroupId !== '' && $outlineGroupId === $coreTeamGroupId) {
            return $user->coreTeams->contains(fn (CoreTeam $team) => (bool) $team->is_active);
        }

        if ($xcoreTeamGroupId !== '' && $outlineGroupId === $xcoreTeamGroupId) {
            $hasActive = $user->coreTeams->contains(fn (CoreTeam $team) => (bool) $team->is_active);
            $hasInactive = $user->coreTeams->contains(fn (CoreTeam $team) => ! $team->is_active);

            return ! $hasActive && $hasInactive;
        }

        return $default;
    }

    /**
     * @param  array<string, OutlineUser>  $staleMembers
     * @param  array<string, array<string, true>>  $existingSharedMemberIds
     */
    private function reconcileRemovedMembersSharedGroups(
        array $staleMembers,
        array &$existingSharedMemberIds,
        string $coreTeamGroupId,
        string $xcoreTeamGroupId,
    ): void {
        /** @var array<string, ?string> $staleUserEmails */
        $staleUserEmails = [];

        foreach ($staleMembers as $outlineUserId => $member) {
            $email = is_string($member->email) && trim($member->email) !== ''
                ? strtolower(trim($member->email))
                : null;

            if ($email === null) {
                try {
                    $outlineUser = $this->getUser($outlineUserId);
                    $this->ensureBaseViewerRole($outlineUserId, $outlineUser, ignoreNotFound: true);
                    $email = is_string($outlineUser->email) && trim($outlineUser->email) !== ''
                        ? strtolower(trim($outlineUser->email))
                        : null;
                } catch (RequestException $exception) {
                    if ($exception->response?->status() === 404) {
                        continue;
                    }

                    throw $exception;
                }
            }

            $staleUserEmails[$outlineUserId] = $email;
        }

        $localUsersByEmail = $this->loadLocalUsersByEmail(
            array_values(array_unique(array_filter($staleUserEmails)))
        );

        foreach ($staleUserEmails as $outlineUserId => $normalizedEmail) {
            $localUser = $normalizedEmail !== null ? ($localUsersByEmail[$normalizedEmail] ?? null) : null;

            foreach ($existingSharedMemberIds as $sharedGroupId => &$memberSet) {
                $shouldBelong = $this->shouldUserBelongToSharedGroup(
                    $localUser,
                    $sharedGroupId,
                    default: false,
                    coreTeamGroupId: $coreTeamGroupId,
                    xcoreTeamGroupId: $xcoreTeamGroupId,
                );
                $currentlyInGroup = isset($memberSet[$outlineUserId]);

                if ($shouldBelong && ! $currentlyInGroup) {
                    $this->addUserToGroup($sharedGroupId, $outlineUserId);
                    $memberSet[$outlineUserId] = true;
                } elseif (! $shouldBelong && $currentlyInGroup) {
                    $this->removeUserFromGroupSafely($sharedGroupId, $outlineUserId);
                    unset($memberSet[$outlineUserId]);
                }
            }
            unset($memberSet);
        }
    }

    /**
     * @param  array<string, OutlineUser>  $groupMembers
     * @param  string[]  $sharedGroupIds
     * @param  string[]  $fallbackMemberEmails
     */
    private function reconcileDeletedGroupSharedGroups(
        array $groupMembers,
        array $sharedGroupIds,
        array $fallbackMemberEmails,
    ): void {
        /** @var array<string, ?string> $outlineUsersToReconcile */
        $outlineUsersToReconcile = [];
        $resolvedEmails = [];

        foreach ($groupMembers as $outlineUserId => $member) {
            $member = $this->ensureBaseViewerRole($outlineUserId, $member, ignoreNotFound: true);

            $email = is_string($member->email) && trim($member->email) !== ''
                ? strtolower(trim($member->email))
                : null;

            if ($email === null) {
                try {
                    $fullUser = $this->getUser($outlineUserId);
                    $this->ensureBaseViewerRole($outlineUserId, $fullUser, ignoreNotFound: true);
                    $email = is_string($fullUser->email) && trim($fullUser->email) !== ''
                        ? strtolower(trim($fullUser->email))
                        : null;
                } catch (RequestException $exception) {
                    if ($exception->response?->status() === 404) {
                        continue;
                    }

                    throw $exception;
                }
            }

            $outlineUsersToReconcile[$outlineUserId] = $email;

            if ($email !== null) {
                $resolvedEmails[$email] = true;
            }
        }

        $remainingFallbackEmails = collect($fallbackMemberEmails)
            ->map(fn ($email) => is_string($email) ? strtolower(trim($email)) : '')
            ->filter(fn (string $email) => $email !== '' && ! isset($resolvedEmails[$email]))
            ->unique()
            ->values();

        foreach ($remainingFallbackEmails->chunk(self::PAGE_LIMIT) as $emailChunk) {
            $foundUsers = $this->listUsers([
                'emails' => $emailChunk->values()->all(),
                'filter' => 'all',
                'limit' => self::PAGE_LIMIT,
            ]);

            foreach ($foundUsers as $foundUser) {
                $foundUserId = is_string($foundUser->id) ? trim($foundUser->id) : '';

                if ($foundUserId === '' || array_key_exists($foundUserId, $outlineUsersToReconcile)) {
                    continue;
                }

                $foundUser = $this->ensureBaseViewerRole($foundUserId, $foundUser, ignoreNotFound: true);
                $outlineUsersToReconcile[$foundUserId] = is_string($foundUser->email) && trim($foundUser->email) !== ''
                    ? strtolower(trim($foundUser->email))
                    : null;
            }
        }

        if ($outlineUsersToReconcile === []) {
            return;
        }

        $localUsersByEmail = $this->loadLocalUsersByEmail(
            array_values(array_unique(array_filter($outlineUsersToReconcile)))
        );

        [$coreTeamGroupId, $xcoreTeamGroupId] = $this->configuredSharedOutlineGroupIds();

        /** @var array<string, array<string, true>> $currentSharedMembers */
        $currentSharedMembers = [];
        foreach ($sharedGroupIds as $sharedGroupId) {
            $sharedExists = true;
            $members = $this->fetchGroupMembers($sharedGroupId, $sharedExists);

            if ($sharedExists) {
                $currentSharedMembers[$sharedGroupId] = array_fill_keys(array_keys($members), true);
            }
        }

        foreach ($outlineUsersToReconcile as $outlineUserId => $email) {
            $localUser = $email !== null ? ($localUsersByEmail[$email] ?? null) : null;

            foreach ($currentSharedMembers as $sharedGroupId => $memberSet) {
                $shouldBelong = $this->shouldUserBelongToSharedGroup(
                    $localUser,
                    $sharedGroupId,
                    default: false,
                    coreTeamGroupId: $coreTeamGroupId,
                    xcoreTeamGroupId: $xcoreTeamGroupId,
                );
                $currentlyInSharedGroup = isset($memberSet[$outlineUserId]);

                if ($shouldBelong && ! $currentlyInSharedGroup) {
                    $this->addUserToGroup($sharedGroupId, $outlineUserId);
                } elseif (! $shouldBelong && $currentlyInSharedGroup) {
                    $this->removeUserFromGroupSafely($sharedGroupId, $outlineUserId);
                }
            }
        }
    }

    /**
     * @param  string[]  $normalizedEmails
     * @return array<string, User>
     */
    private function loadLocalUsersByEmail(array $normalizedEmails): array
    {
        if ($normalizedEmails === []) {
            return [];
        }

        $localUsersByEmail = [];

        foreach (array_chunk($normalizedEmails, self::PAGE_LIMIT) as $emailChunk) {
            $placeholders = implode(', ', array_fill(0, count($emailChunk), '?'));
            $users = User::with(['coreTeams:id,is_active'])
                ->select(['users.id', 'users.email_address'])
                ->whereRaw("LOWER(TRIM(email_address)) IN ({$placeholders})", $emailChunk)
                ->get();

            foreach ($users as $user) {
                if (is_string($user->email_address) && trim($user->email_address) !== '') {
                    $localUsersByEmail[strtolower(trim($user->email_address))] = $user;
                }
            }
        }

        return $localUsersByEmail;
    }

    private function findOrCreateCollection(string $name): OutlineCollection
    {
        $offset = 0;

        do {
            $collections = $this->listCollections([
                'limit' => self::PAGE_LIMIT,
                'offset' => $offset,
            ]);

            $matched = $collections->first(
                fn (OutlineCollection $collection) => is_string($collection->name) && $collection->name === $name
            );

            if ($matched !== null) {
                $matchedId = $this->requireRemoteId($matched->id, 'collection');

                if (is_string($matched->permission)) {
                    $updated = $this->updateCollection($matchedId, new OutlineCollection(
                        id: Optional::create(),
                        name: $name,
                        description: Optional::create(),
                        permission: null,
                        icon: Optional::create(),
                        color: Optional::create(),
                        sharing: Optional::create(),
                        url: Optional::create(),
                        urlId: Optional::create(),
                    ));

                    $this->requireRemoteId($updated->id, 'collection');

                    return $updated;
                }

                return $matched;
            }

            $offset += self::PAGE_LIMIT;
        } while ($collections->count() === self::PAGE_LIMIT);

        $created = $this->createCollection(new OutlineCollection(
            id: Optional::create(),
            name: $name,
            description: Optional::create(),
            permission: null,
            icon: Optional::create(),
            color: Optional::create(),
            sharing: Optional::create(),
            url: Optional::create(),
            urlId: Optional::create(),
        ));

        $this->requireRemoteId($created->id, 'collection');

        return $created;
    }

    /**
     * @param  string[]  $readOnlyGroupIds
     */
    private function syncCollectionGroups(
        string $collectionId,
        string $owningGroupId,
        array $readOnlyGroupIds,
    ): bool {
        try {
            $this->addGroupToCollection($collectionId, $owningGroupId, OutlinePermission::READ_WRITE);
        } catch (RequestException $exception) {
            if ($exception->response?->status() !== 404) {
                throw $exception;
            }

            return false;
        }

        $filteredReadOnlyGroupIds = array_values(array_unique(array_filter(
            array_map(fn ($id) => is_string($id) ? trim($id) : '', $readOnlyGroupIds),
            fn (string $groupId) => $groupId !== '' && $groupId !== $owningGroupId,
        )));

        foreach ($filteredReadOnlyGroupIds as $groupId) {
            $this->addGroupToCollection($collectionId, $groupId, OutlinePermission::READ);
        }

        return true;
    }

    /**
     * @return Collection<int, OutlineUser>
     */
    private function listUsers(array $filters = []): Collection
    {
        $response = Http::outline()
            ->post('/api/users.list', $filters)
            ->throw();

        return OutlineUser::collect($response->json('data', []), Collection::class);
    }

    private function getUser(string $userId): OutlineUser
    {
        $normalizedId = $this->requireNonEmptyUserId($userId);

        $response = Http::outline()
            ->post('/api/users.info', [
                'id' => $normalizedId,
            ])
            ->throw();

        return OutlineUser::from($response->json('data'));
    }

    private function updateUser(string $userId, OutlineUser $userData): OutlineUser
    {
        $normalizedId = $this->requireNonEmptyUserId($userId);

        $payload = [
            'id' => $normalizedId,
        ];

        if (! $userData->name instanceof Optional) {
            $payload['name'] = $userData->name;
        }

        if (! $userData->avatarUrl instanceof Optional) {
            $payload['avatarUrl'] = $userData->avatarUrl;
        }

        if (count($payload) === 1) {
            return $this->getUser($normalizedId);
        }

        $response = Http::outline()
            ->post('/api/users.update', $payload)
            ->throw();

        return OutlineUser::from($response->json('data'));
    }

    private function updateUserRole(string $userId, OutlineUserRole $role): OutlineUser
    {
        $normalizedId = $this->requireNonEmptyUserId($userId);

        $response = Http::outline()
            ->post('/api/users.update_role', [
                'id' => $normalizedId,
                'role' => $role->value,
            ])
            ->throw();

        return OutlineUser::from($response->json('data'));
    }

    /**
     * @param  array<int, Invite>  $invites
     * @return Collection<int, OutlineUser>
     */
    private function inviteUsers(array $invites, bool $suppressEmail = false): Collection
    {
        if ($invites === []) {
            return collect();
        }

        $payload = [
            'invites' => array_map(
                fn (Invite $invite) => $invite->toArray(),
                array_values($invites),
            ),
            'suppressEmail' => $suppressEmail,
        ];

        $response = Http::outline()
            ->post('/api/users.invite', $payload)
            ->throw();

        return OutlineUser::collect($response->json('data.users', []), Collection::class);
    }

    /**
     * @return Collection<int, OutlineGroup>
     */
    private function listGroups(array $filters = []): Collection
    {
        $response = Http::outline()
            ->post('/api/groups.list', $filters)
            ->throw();

        return OutlineGroup::collect($response->json('data.groups', []), Collection::class);
    }

    private function createGroup(OutlineGroup $groupData): OutlineGroup
    {
        $response = Http::outline()
            ->post('/api/groups.create', $groupData->toArray())
            ->throw();

        return OutlineGroup::from($response->json('data'));
    }

    private function updateGroup(string $groupId, OutlineGroup $groupData): OutlineGroup
    {
        $response = Http::outline()
            ->post('/api/groups.update', array_merge($groupData->toArray(), [
                'id' => $groupId,
            ]))
            ->throw();

        return OutlineGroup::from($response->json('data'));
    }

    private function deleteRemoteGroup(string $groupId): bool
    {
        $response = Http::outline()
            ->post('/api/groups.delete', [
                'id' => $groupId,
            ])
            ->throw();

        return (bool) $response->json('success', $response->successful());
    }

    /**
     * @return Collection<int, OutlineUser>
     */
    private function listGroupMembers(string $groupId, array $filters = []): Collection
    {
        $response = Http::outline()
            ->post('/api/groups.memberships', array_merge($filters, [
                'id' => $groupId,
            ]))
            ->throw();

        return OutlineUser::collect($response->json('data.users', []), Collection::class);
    }

    private function addUserToGroup(
        string $groupId,
        string $userId,
        ?OutlineGroupPermission $permission = null,
    ): bool {
        $payload = [
            'id' => $groupId,
            'userId' => $userId,
        ];

        if ($permission !== null) {
            $payload['permission'] = $permission->value;
        }

        $response = Http::outline()
            ->post('/api/groups.add_user', $payload)
            ->throw();

        return $response->successful();
    }

    private function removeUserFromGroup(string $groupId, string $userId): bool
    {
        $response = Http::outline()
            ->post('/api/groups.remove_user', [
                'id' => $groupId,
                'userId' => $userId,
            ])
            ->throw();

        return $response->successful();
    }

    /**
     * @return Collection<int, OutlineCollection>
     */
    private function listCollections(array $filters = []): Collection
    {
        $response = Http::outline()
            ->post('/api/collections.list', $filters)
            ->throw();

        return OutlineCollection::collect($response->json('data', []), Collection::class);
    }

    private function createCollection(OutlineCollection $collectionData): OutlineCollection
    {
        $response = Http::outline()
            ->post('/api/collections.create', $collectionData->toArray())
            ->throw();

        return OutlineCollection::from($response->json('data'));
    }

    private function updateCollection(string $collectionId, OutlineCollection $collectionData): OutlineCollection
    {
        $response = Http::outline()
            ->post('/api/collections.update', array_merge($collectionData->toArray(), [
                'id' => $collectionId,
            ]))
            ->throw();

        return OutlineCollection::from($response->json('data'));
    }

    /**
     * @return Collection<int, CollectionGroupMembership>
     */
    private function addGroupToCollection(
        string $collectionId,
        string $groupId,
        OutlinePermission $permission,
    ): Collection {
        $response = Http::outline()
            ->post('/api/collections.add_group', [
                'id' => $collectionId,
                'groupId' => $groupId,
                'permission' => $permission->value,
            ])
            ->throw();

        return CollectionGroupMembership::collect(
            $response->json('data.groupMemberships') ?? $response->json('data.collectionGroupMemberships', []),
            Collection::class,
        );
    }

    /**
     * @param  array<int, mixed>|null  $ids
     * @return string[]
     */
    private function normalizeGroupIdList(?array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($id) => is_string($id) ? trim($id) : '',
            $ids ?? [],
        ))));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function configuredSharedOutlineGroupIds(): array
    {
        $coreTeamGroupId = is_string($v = config('services.outline.core_team_group_id')) ? trim($v) : '';
        $xcoreTeamGroupId = is_string($v = config('services.outline.xcore_team_group_id')) ? trim($v) : '';

        return [$coreTeamGroupId, $xcoreTeamGroupId];
    }

    private function requireNonEmptyUserId(string $userId): string
    {
        $normalized = trim($userId);

        if ($normalized === '') {
            throw new InvalidArgumentException('Outline user ID cannot be empty.');
        }

        return $normalized;
    }

    private function requireRemoteId(mixed $id, string $resource): string
    {
        if ($id instanceof Optional || ! is_scalar($id) || is_bool($id)) {
            throw new RuntimeException("Outline {$resource} response is missing a valid scalar id.");
        }

        $normalized = trim((string) $id);

        if ($normalized === '') {
            throw new RuntimeException("Outline {$resource} response returned an empty id.");
        }

        return $normalized;
    }
}
