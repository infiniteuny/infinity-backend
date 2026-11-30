<?php

namespace Tests\Unit\Data\Outline;

use App\Data\Outline\User as OutlineUser;
use App\Enums\OutlineUserRole;
use App\Models\User as UserModel;
use Tests\TestCase;

class UserTest extends TestCase
{
    public function test_from_model_defaults_role_to_viewer_and_omits_optional_fields(): void
    {
        $model = new UserModel([
            'name' => '  Alice Putri  ',
            'email_address' => '  ALICE@InfiniteUNY.id  ',
        ]);

        $dto = OutlineUser::fromModel($model);
        $payload = $dto->toArray();

        $this->assertArrayNotHasKey('id', $payload);
        $this->assertArrayNotHasKey('isSuspended', $payload);
        $this->assertArrayNotHasKey('avatarUrl', $payload);
        $this->assertSame('Alice Putri', $payload['name']);
        $this->assertSame('alice@infiniteuny.id', $payload['email']);
        $this->assertSame(OutlineUserRole::VIEWER->value, $payload['role']);
    }
}
