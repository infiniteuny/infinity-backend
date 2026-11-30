<?php

namespace App\Data\Outline;

use App\Enums\OutlineUserRole;
use App\Models\User;
use Spatie\LaravelData\Data;

class Invite extends Data
{
    public function __construct(
        public string $name,
        public string $email,
        public string $role = OutlineUserRole::VIEWER->value,
    ) {}

    public static function fromModel(User $user, OutlineUserRole $role = OutlineUserRole::VIEWER): self
    {
        return new self(
            name: trim((string) $user->name),
            email: strtolower(trim((string) $user->email_address)),
            role: $role->value,
        );
    }
}
