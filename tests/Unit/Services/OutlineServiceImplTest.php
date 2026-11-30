<?php

namespace Tests\Unit\Services;

use App\Data\Outline\User as OutlineUser;
use App\Enums\OutlinePermission;
use App\Enums\OutlineUserRole;
use App\Models\Degree;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Major;
use App\Models\User;
use App\Services\OutlineService;
use App\Services\OutlineServiceImpl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Spatie\LaravelData\Optional;
use Tests\TestCase;

class OutlineServiceImplTest extends TestCase
{
    use RefreshDatabase;

    private const BASE_URL = 'https://docs.infiniteuny.id';

    private const TOKEN = 'ol_api_test_token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.outline.base_url' => self::BASE_URL,
            'services.outline.token' => self::TOKEN,
        ]);
    }

    public function test_service_singleton_exposes_only_high_level_public_contract_and_hides_rpc_helpers(): void
    {
        Http::fake();

        $service = app(OutlineService::class);

        $this->assertInstanceOf(OutlineServiceImpl::class, $service);
        $this->assertSame($service, app(OutlineService::class));
        $this->assertTrue($service->isConfigured());

        config(['services.outline.token' => '   ']);
        $this->assertFalse($service->isConfigured());

        $reflection = new ReflectionClass(OutlineServiceImpl::class);
        $publicMethods = array_map(
            fn (ReflectionMethod $method) => $method->getName(),
            $reflection->getMethods(ReflectionMethod::IS_PUBLIC),
        );
        sort($publicMethods);

        $this->assertSame([
            'deleteGroup',
            'isConfigured',
            'syncCollection',
            'syncGroup',
        ], $publicMethods);

        $service->deleteGroup('   ');
        Http::assertNothingSent();
    }

    public function test_sync_group_sync_collection_and_delete_group_orchestrate_rpc_calls_with_viewer_base_role(): void
    {
        $groupId = '33333333-3333-3333-3333-333333333333';
        $readOnlyGroupId = '11111111-1111-1111-1111-111111111111';
        $collectionId = '44444444-4444-4444-4444-444444444444';
        $bobOutlineId = '55555555-5555-5555-5555-555555555555';
        $aliceOutlineId = '66666666-6666-6666-6666-666666666666';

        $degree = Degree::create(['code' => 'S1', 'name' => 'Sarjana']);
        $faculty = Faculty::create(['code' => 'FT', 'name' => 'Teknik']);
        $major = Major::create([
            'code' => 'PTI',
            'name' => 'Pendidikan Teknik Informatika',
            'degree_id' => $degree->id,
            'faculty_id' => $faculty->id,
        ]);

        $bob = User::create([
            'name' => 'Bob',
            'username' => 'bob',
            'email_address' => 'bob@infiniteuny.id',
            'phone_number' => '+6281111111001',
            'student_id' => '24520241001',
            'major_id' => $major->id,
            'links' => (object) [],
            'is_member' => true,
            'is_extraordinary' => false,
        ]);
        $alice = User::create([
            'name' => 'Alice Updated',
            'username' => 'alice',
            'email_address' => 'alice@infiniteuny.id',
            'phone_number' => '+6281111111002',
            'student_id' => '24520241002',
            'major_id' => $major->id,
            'links' => (object) [],
            'is_member' => true,
            'is_extraordinary' => false,
        ]);

        $group = Group::create(['name' => 'Core Team 2025']);
        $group->users()->sync([$bob->id, $alice->id]);

        Http::fake([
            self::BASE_URL.'/api/groups.list' => Http::response(['data' => ['groups' => []]]),
            self::BASE_URL.'/api/groups.create' => Http::response([
                'data' => [
                    'id' => $groupId,
                    'name' => 'Core Team 2025',
                    'memberCount' => 0,
                ],
            ]),
            self::BASE_URL.'/api/users.list' => Http::response([
                'data' => [[
                    'id' => $aliceOutlineId,
                    'name' => 'Alice Old',
                    'email' => 'alice@infiniteuny.id',
                    'role' => 'member',
                    'isSuspended' => false,
                ]],
            ]),
            self::BASE_URL.'/api/users.invite' => Http::response([
                'data' => [
                    'users' => [[
                        'id' => $bobOutlineId,
                        'name' => 'Bob',
                        'email' => 'bob@infiniteuny.id',
                        'role' => 'viewer',
                        'isSuspended' => false,
                    ]],
                ],
            ]),
            self::BASE_URL.'/api/users.update' => Http::response([
                'data' => [
                    'id' => $aliceOutlineId,
                    'name' => 'Alice Updated',
                    'email' => 'alice@infiniteuny.id',
                    'role' => 'member',
                    'isSuspended' => false,
                ],
            ]),
            self::BASE_URL.'/api/users.update_role' => Http::response([
                'data' => [
                    'id' => $aliceOutlineId,
                    'name' => 'Alice Updated',
                    'email' => 'alice@infiniteuny.id',
                    'role' => 'viewer',
                    'isSuspended' => false,
                ],
            ]),
            self::BASE_URL.'/api/groups.memberships' => Http::response(['data' => ['users' => []]]),
            self::BASE_URL.'/api/groups.add_user' => Http::response([
                'data' => ['users' => [], 'groups' => [], 'groupMemberships' => []],
            ]),
            self::BASE_URL.'/api/collections.list' => Http::response(['data' => []]),
            self::BASE_URL.'/api/collections.create' => Http::response([
                'data' => [
                    'id' => $collectionId,
                    'name' => 'Core Team 2025',
                    'permission' => null,
                ],
            ]),
            self::BASE_URL.'/api/collections.add_group' => Http::response([
                'data' => ['collectionGroupMemberships' => []],
            ]),
            self::BASE_URL.'/api/groups.delete' => Http::response(['success' => true]),
        ]);

        $service = app(OutlineService::class);

        $groupRecreated = true;
        $resolvedGroupId = $service->syncGroup(
            group: $group,
            docsGroupId: null,
            docsParentIds: [$readOnlyGroupId],
            suppressInviteEmail: true,
            groupRecreated: $groupRecreated,
        );

        $owningGroupFound = false;
        $resolvedCollectionId = $service->syncCollection(
            name: 'Core Team 2025',
            owningGroupId: $resolvedGroupId,
            docsCollectionId: null,
            readOnlyGroupIds: [$readOnlyGroupId],
            owningGroupFound: $owningGroupFound,
        );

        $service->deleteGroup($resolvedGroupId);

        $this->assertFalse($groupRecreated);
        $this->assertSame($groupId, $resolvedGroupId);
        $this->assertTrue($owningGroupFound);
        $this->assertSame($collectionId, $resolvedCollectionId);

        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/groups.create'
            && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && $r['name'] === 'Core Team 2025');
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/users.invite'
            && $r['invites'][0]['email'] === 'bob@infiniteuny.id'
            && $r['invites'][0]['role'] === 'viewer'
            && $r['suppressEmail'] === true);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/users.update'
            && $r->data() === ['id' => $aliceOutlineId, 'name' => 'Alice Updated']);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/users.update_role'
            && $r->data() === ['id' => $aliceOutlineId, 'role' => 'viewer']);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/collections.add_group'
            && $r['groupId'] === $groupId
            && $r['permission'] === OutlinePermission::READ_WRITE->value);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/collections.add_group'
            && $r['groupId'] === $readOnlyGroupId
            && $r['permission'] === OutlinePermission::READ->value);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/groups.delete'
            && $r['id'] === $groupId);
    }

    public function test_private_rpc_guards_reject_blank_ids_avoid_noop_writes_and_handle_role_errors(): void
    {
        $userId = '55555555-5555-5555-5555-555555555555';

        Http::fake([
            self::BASE_URL.'/api/users.info' => Http::response([
                'data' => [
                    'id' => $userId,
                    'name' => 'Unchanged',
                    'email' => 'unchanged@infiniteuny.id',
                    'role' => 'viewer',
                ],
            ]),
            self::BASE_URL.'/api/users.update_role' => Http::sequence()
                ->push(['ok' => false, 'message' => 'You cannot change your own role'], 400)
                ->push(['ok' => false, 'error' => 'not_found'], 404)
                ->push(['ok' => false, 'error' => 'internal_error'], 500),
        ]);

        $service = app(OutlineServiceImpl::class);
        $reflection = new ReflectionClass($service);

        $getUser = $reflection->getMethod('getUser');
        $updateUser = $reflection->getMethod('updateUser');
        $updateUserRole = $reflection->getMethod('updateUserRole');
        $ensureViewer = $reflection->getMethod('ensureBaseViewerRole');
        $requireRemoteId = $reflection->getMethod('requireRemoteId');

        $noopResult = $updateUser->invoke($service, $userId, new OutlineUser(
            id: Optional::create(),
            name: Optional::create(),
            email: Optional::create(),
            role: Optional::create(),
            isSuspended: Optional::create(),
            avatarUrl: Optional::create(),
        ));

        $this->assertSame('Unchanged', $noopResult->name);
        Http::assertNotSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/users.update');
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE_URL.'/api/users.info' && $r['id'] === $userId);

        foreach ([
            fn () => $getUser->invoke($service, '   '),
            fn () => $updateUser->invoke($service, '   ', OutlineUser::from(['name' => 'X'])),
            fn () => $updateUserRole->invoke($service, '   ', OutlineUserRole::VIEWER),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected blank userId to throw InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach ([Optional::create(), null, true, false, '   '] as $invalidId) {
            try {
                $requireRemoteId->invoke($service, $invalidId, 'user');
                $this->fail('Expected invalid remote ID to throw RuntimeException.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }

        $guestUser = OutlineUser::from([
            'id' => $userId,
            'name' => 'Token Owner',
            'email' => 'owner@infiniteuny.id',
            'role' => 'guest',
            'isSuspended' => false,
        ]);

        $this->assertSame('guest', $ensureViewer->invoke($service, $userId, $guestUser)->role);
        $this->assertSame('guest', $ensureViewer->invoke($service, $userId, $guestUser, true)->role);

        try {
            $ensureViewer->invoke($service, $userId, $guestUser);
            $this->fail('Expected 500 error from update_role to be rethrown.');
        } catch (RequestException $e) {
            $this->assertSame(500, $e->response?->status());
        }
    }
}
