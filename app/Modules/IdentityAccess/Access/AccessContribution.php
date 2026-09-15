<?php

namespace App\Modules\IdentityAccess\Access;

/**
 * Part of the signed-in account's access description returned by /me.
 */
final readonly class AccessContribution
{
    /**
     * @param  list<array<string, mixed>>  $roles
     * @param  list<array<string, mixed>>  $memberships
     * @param  list<array<string, mixed>>  $contexts
     * @param  list<array<string, mixed>>  $permissions
     * @param  array<string, mixed>  $attributes  additional top-level /me fields
     */
    public function __construct(
        public array $roles = [],
        public array $memberships = [],
        public array $contexts = [],
        public array $permissions = [],
        public array $attributes = [],
    ) {}
}
