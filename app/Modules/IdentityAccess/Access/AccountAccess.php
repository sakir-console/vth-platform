<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Models\User;
use Illuminate\Contracts\Container\Container;

/**
 * Describes what the signed-in account can reach: roles with their scope,
 * institute memberships, usable contexts and effective permissions per
 * scope. Descriptive only — every request is authorised again on the server,
 * and a context chosen by a client grants nothing by itself.
 */
final class AccountAccess
{
    public const TAG = 'vth.account-access';

    public function __construct(private readonly Container $container) {}

    /**
     * @return array<string, mixed>
     */
    public function describe(User $user): array
    {
        $roles = $memberships = $contexts = $permissions = $attributes = [];

        /** @var ContributesAccountAccess $contributor */
        foreach ($this->container->tagged(self::TAG) as $contributor) {
            $contribution = $contributor->contribute($user);

            array_push($roles, ...$contribution->roles);
            array_push($memberships, ...$contribution->memberships);
            array_push($contexts, ...$contribution->contexts);
            array_push($permissions, ...$contribution->permissions);
            $attributes = [...$attributes, ...$contribution->attributes];
        }

        return [
            'roles' => $roles,
            'memberships' => $memberships,
            'contexts' => $contexts,
            'default_context' => $contexts[0]['key'] ?? null,
            'permissions' => $permissions,
            ...$attributes,
        ];
    }
}
