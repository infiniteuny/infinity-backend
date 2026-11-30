<?php

namespace Tests\Unit\Data\Outline;

use App\Data\Outline\Invite;
use App\Enums\OutlineUserRole;
use App\Models\User;
use Tests\TestCase;

class InviteTest extends TestCase
{
    public function test_defaults_role_to_viewer_and_normalizes_model_attributes(): void
    {
        $direct = new Invite(name: 'Bob', email: 'bob@infiniteuny.id');

        $this->assertSame([
            'name' => 'Bob',
            'email' => 'bob@infiniteuny.id',
            'role' => OutlineUserRole::VIEWER->value,
        ], $direct->toArray());

        $user = new User([
            'name' => '  Alice Putri  ',
            'email_address' => '  ALICE@InfiniteUNY.id  ',
        ]);

        $fromModel = Invite::fromModel($user);

        $this->assertSame([
            'name' => 'Alice Putri',
            'email' => 'alice@infiniteuny.id',
            'role' => OutlineUserRole::VIEWER->value,
        ], $fromModel->toArray());
    }
}
