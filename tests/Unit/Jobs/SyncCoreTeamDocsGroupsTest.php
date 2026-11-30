<?php

namespace Tests\Unit\Jobs;

use App\Jobs\CreateDocsGroup;
use App\Jobs\SyncCoreTeamDocsGroups;
use App\Jobs\UpdateDocsGroup;
use App\Models\CoreTeam;
use App\Models\Degree;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\GroupIntegration;
use App\Models\Major;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class SyncCoreTeamDocsGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_create_and_update_docs_group_for_active_cohorts_with_collection_followup(): void
    {
        config([
            'services.outline.core_team_group_id' => 'ct-docs-id',
            'services.outline.xcore_team_group_id' => 'xct-docs-id',
        ]);

        Bus::fake([CreateDocsGroup::class, UpdateDocsGroup::class]);

        $newGroup = Group::create(['name' => 'Core Team 2026']);
        CoreTeam::create(['year' => 2026, 'is_active' => true, 'group_id' => $newGroup->id]);

        $staleGroup = Group::create(['name' => 'Core Team 2025']);
        CoreTeam::create(['year' => 2025, 'is_active' => true, 'group_id' => $staleGroup->id]);
        GroupIntegration::create([
            'group_id' => $staleGroup->id,
            'docs_group_id' => 'existing-docs-group',
            'docs_group_last_synced_at' => now()->subHour(),
        ]);

        $degree = Degree::create(['code' => 'S1', 'name' => 'Sarjana']);
        $faculty = Faculty::create(['code' => 'FT', 'name' => 'Teknik']);
        $major = Major::create([
            'code' => 'PTI',
            'name' => 'Pendidikan Teknik Informatika',
            'degree_id' => $degree->id,
            'faculty_id' => $faculty->id,
        ]);

        $userUpdatedGroup = Group::create(['name' => 'Core Team 2027']);
        $userUpdatedTeam = CoreTeam::create(['year' => 2027, 'is_active' => true, 'group_id' => $userUpdatedGroup->id]);
        $member = User::create([
            'name' => 'Updated Member',
            'username' => 'updmember',
            'email_address' => 'updmember@infiniteuny.id',
            'phone_number' => '+6281111111401',
            'student_id' => '24520241401',
            'major_id' => $major->id,
            'links' => (object) [],
            'is_member' => true,
            'is_extraordinary' => false,
        ]);
        $userUpdatedGroup->users()->sync([$member->id]);

        Group::whereKey($userUpdatedGroup->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        CoreTeam::whereKey($userUpdatedTeam->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        GroupIntegration::create([
            'group_id' => $userUpdatedGroup->id,
            'docs_group_id' => 'existing-docs-group-2027',
            'docs_group_last_synced_at' => Carbon::parse('2026-01-01 01:00:00'),
        ]);
        User::whereKey($member->id)->update(['updated_at' => Carbon::parse('2026-01-01 02:00:00')]);

        $upToDateGroup = Group::create(['name' => 'Core Team 2028']);
        $upToDateTeam = CoreTeam::create(['year' => 2028, 'is_active' => true, 'group_id' => $upToDateGroup->id]);
        Group::whereKey($upToDateGroup->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        CoreTeam::whereKey($upToDateTeam->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        GroupIntegration::create([
            'group_id' => $upToDateGroup->id,
            'docs_group_id' => 'existing-docs-group-2028',
            'docs_group_last_synced_at' => Carbon::parse('2026-01-01 03:00:00'),
        ]);

        (new SyncCoreTeamDocsGroups)->handle();

        Bus::assertDispatched(
            CreateDocsGroup::class,
            fn (CreateDocsGroup $job) => $job->group->is($newGroup)
                && $job->docsParentIds === ['ct-docs-id']
                && $job->docsRemoveParentIds === ['xct-docs-id']
                && $job->syncCollectionAfter === true,
        );
        Bus::assertDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($staleGroup)
                && $job->syncCollectionAfter === true,
        );
        Bus::assertDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($userUpdatedGroup)
                && $job->syncCollectionAfter === true,
        );
        Bus::assertNotDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($upToDateGroup),
        );
    }
}
