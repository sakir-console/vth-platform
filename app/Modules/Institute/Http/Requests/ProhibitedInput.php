<?php

namespace App\Modules\Institute\Http\Requests;

/**
 * Access, ownership and account-state fields a client can never set on
 * instructor endpoints. They are refused (422) rather than ignored, so a
 * client that tries to choose a role, an institute or a status learns it is
 * not allowed. Tenant context comes from the path and the signed-in user's
 * own membership only.
 */
final class ProhibitedInput
{
    private const FIELDS = [
        'role',
        'roles',
        'permission',
        'permissions',
        'scope',
        'institute_id',
        'membership_id',
        'user_id',
        'applicant_user_id',
        'origin',
        'account_status',
        'must_change_password',
        'verified_at',
    ];

    /**
     * @return array<string, list<string>>
     */
    public static function rules(string ...$extra): array
    {
        return array_fill_keys([...self::FIELDS, ...$extra], ['prohibited']);
    }
}
