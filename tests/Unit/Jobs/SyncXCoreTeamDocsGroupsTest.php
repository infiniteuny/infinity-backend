<?php

namespace Tests\Unit\Jobs;

use App\Jobs\SyncXCoreTeamDocsGroups;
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

class SyncXCoreTeamDocsGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_update_docs_group_for_inactive_cohorts_with_ex_parent_mapping(): void
    {
        config([
            'services.outline.core_team_group_id' => 'ct-docs-id',
            'services.outline.xcore_team_group_id' => 'xct-docs-id',
        ]);

        Bus::fake([UpdateDocsGroup::class]);

        $inactiveGroup = Group::create(['name' => 'Core Team 2024']);
        CoreTeam::create(['year' => 2024, 'is_active' => false, 'group_id' => $inactiveGroup->id]);
        GroupIntegration::create([
            'group_id' => $inactiveGroup->id,
            'docs_group_id' => 'docs-group-2024',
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

        $userUpdatedInactiveGroup = Group::create(['name' => 'Core Team 2023']);
        $userUpdatedInactiveTeam = CoreTeam::create(['year' => 2023, 'is_active' => false, 'group_id' => $userUpdatedInactiveGroup->id]);
        $alumni = User::create([
            'name' => 'Updated Alumni',
            'username' => 'updalumni',
            'email_address' => 'updalumni@infiniteuny.id',
            'phone_number' => '+6281111111402',
            'student_id' => '24520241402',
            'major_id' => $major->id,
            'links' => (object) [],
            'is_member' => true,
            'is_extraordinary' => false,
        ]);
        $userUpdatedInactiveGroup->users()->sync([$alumni->id]);

        Group::whereKey($userUpdatedInactiveGroup->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        CoreTeam::whereKey($userUpdatedInactiveTeam->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        GroupIntegration::create([
            'group_id' => $userUpdatedInactiveGroup->id,
            'docs_group_id' => 'docs-group-2023',
            'docs_group_last_synced_at' => Carbon::parse('2026-01-01 01:00:00'),
        ]);
        User::whereKey($alumni->id)->update(['updated_at' => Carbon::parse('2026-01-01 02:00:00')]);

        $sharedExGroup = Group::create(['name' => 'Ex Core Team']);
        Group::whereKey($sharedExGroup->id)->update(['updated_at' => Carbon::parse('2026-01-01 02:30:00')]);

        $sharedTransitionGroup = Group::create(['name' => 'Core Team 2022']);
        $sharedTransitionTeam = CoreTeam::create(['year' => 2022, 'is_active' => false, 'group_id' => $sharedTransitionGroup->id]);
        Group::whereKey($sharedTransitionGroup->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        CoreTeam::whereKey($sharedTransitionTeam->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        GroupIntegration::create([
            'group_id' => $sharedTransitionGroup->id,
            'docs_group_id' => 'docs-group-2022',
            'docs_group_last_synced_at' => Carbon::parse('2026-01-01 02:00:00'),
        ]);

        $upToDateInactiveGroup = Group::create(['name' => 'Core Team 2021']);
        $upToDateInactiveTeam = CoreTeam::create(['year' => 2021, 'is_active' => false, 'group_id' => $upToDateInactiveGroup->id]);
        Group::whereKey($upToDateInactiveGroup->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        CoreTeam::whereKey($upToDateInactiveTeam->id)->update(['updated_at' => Carbon::parse('2026-01-01 00:00:00')]);
        GroupIntegration::create([
            'group_id' => $upToDateInactiveGroup->id,
            'docs_group_id' => 'docs-group-2021',
            'docs_group_last_synced_at' => Carbon::parse('2026-01-01 03:00:00'),
        ]);

        (new SyncXCoreTeamDocsGroups)->handle();

        Bus::assertDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($inactiveGroup)
                && $job->docsParentIds === ['xct-docs-id']
                && $job->docsRemoveParentIds === ['ct-docs-id']
                && $job->syncCollectionAfter === true,
        );
        Bus::assertDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($userUpdatedInactiveGroup)
                && $job->syncCollectionAfter === true,
        );
        Bus::assertDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($sharedTransitionGroup)
                && $job->syncCollectionAfter === true,
        );
        Bus::assertNotDispatched(
            UpdateDocsGroup::class,
            fn (UpdateDocsGroup $job) => $job->group->is($upToDateInactiveGroup),
        );
    }
}
