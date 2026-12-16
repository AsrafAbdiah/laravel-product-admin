<?php

namespace App\Support;

use App\Models\Team;

/**
 * One shop someone belongs to: their role there and how many members it has.
 */
final readonly class ShopMembership
{
    public function __construct(
        public Team $team,
        public ?string $role,
        public int $members,
    ) {}

    public function isOwner(): bool
    {
        return $this->role === Roles::OWNER;
    }

    /**
     * The owner must hand this shop over or delete it before closing their account.
     */
    public function keepsOwnerHere(): bool
    {
        return $this->isOwner() && $this->members > 1;
    }

    /**
     * Nobody else is in it, so it goes when the owner's account goes.
     */
    public function goesWithOwner(): bool
    {
        return $this->isOwner() && $this->members === 1;
    }
}
