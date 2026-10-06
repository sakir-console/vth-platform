<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;

final class InstitutePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function institute(Institute $institute): array
    {
        return [
            'id' => $institute->id,
            'name' => $institute->name,
            'name_en' => $institute->name_en,
            'eiin' => $institute->eiin,
            'eiin_verification' => 'not_verified',
            'type' => $institute->type->value,
            'address' => [
                'address_line' => $institute->address_line,
                'division' => $institute->division,
                'district' => $institute->district,
                'upazila' => $institute->upazila,
                'union_name' => $institute->union_name,
            ],
            'contact' => ['phone' => $institute->contact_phone, 'email' => $institute->contact_email],
            'head' => ['name' => $institute->head_name, 'designation' => $institute->head_designation],
            'status' => $institute->status->value,
            'approved_at' => $institute->approved_at?->toIso8601String(),
            'setup_completed_at' => $institute->setup_completed_at?->toIso8601String(),
            'created_at' => $institute->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(Institute $institute): array
    {
        return [
            'id' => $institute->id,
            'name' => $institute->name,
            'name_en' => $institute->name_en,
            'eiin' => $institute->eiin,
            'type' => $institute->type->value,
            'division' => $institute->division,
            'district' => $institute->district,
            'status' => $institute->status->value,
            'approved_at' => $institute->approved_at?->toIso8601String(),
            'setup_completed_at' => $institute->setup_completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function membership(InstituteMembership $membership): array
    {
        $membership->loadMissing(['user', 'roles']);

        return [
            'id' => $membership->id,
            'status' => $membership->status->value,
            'roles' => $membership->roles->pluck('key')->sort()->values()->all(),
            'activated_at' => $membership->activated_at?->toIso8601String(),
            'user' => ['id' => $membership->user->id, 'display_name' => $membership->user->display_name],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forPlatform(Institute $institute): array
    {
        $institute->loadMissing(['memberships.user', 'memberships.roles', 'sourceApplication']);
        $source = $institute->sourceApplication;

        return [
            ...self::institute($institute),
            'source_application' => $source === null ? null : [
                'id' => $source->id,
                'status' => $source->status->value,
                'decided_at' => $source->decided_at?->toIso8601String(),
            ],
            'memberships' => $institute->memberships->sortBy('id')->values()->map(fn (InstituteMembership $membership) => self::membership($membership))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forInstituteAdmin(CurrentInstitute $context): array
    {
        $institute = $context->institute;
        $features = app(InstituteFeatures::class)->overview($institute->id);

        return [
            ...self::institute($institute),
            'membership' => [
                ...self::membership($context->membership),
                'permissions' => array_map(fn (PermissionKey $permission) => $permission->value, $context->permissions),
            ],
            'setup' => [
                'approved' => $institute->approved_at !== null,
                'profile_confirmed' => $institute->setup_completed_at !== null,
                'complete' => $institute->approved_at !== null && $institute->setup_completed_at !== null,
            ],
            'has_source_application' => $institute->source_application_id !== null,
            'features' => InstituteFeaturePresenter::forInstitute($features['enabled'], $features['never_enabled']),
        ];
    }
}
