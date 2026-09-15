<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 1D-D access catalog, mirrored by PermissionKey and RoleKey:
 *
 * - Global Admins view and manage institute features.
 * - Institute Admins view and manage Instructor permission grants.
 *
 * Additive and idempotent: existing roles, permissions and assignments are
 * never changed.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'platform.institute_features.view' => 'platform',
        'platform.institute_features.manage' => 'platform',
        'institute.instructor_permissions.view' => 'institute',
        'institute.instructor_permissions.manage' => 'institute',
    ];

    private const ROLE_PERMISSIONS = [
        'global_admin' => [
            'platform.institute_features.view',
            'platform.institute_features.manage',
        ],
        'institute_admin' => [
            'institute.instructor_permissions.view',
            'institute.instructor_permissions.manage',
        ],
    ];

    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s');

        foreach (self::PERMISSIONS as $key => $scope) {
            if (! DB::table('permissions')->where('key', $key)->exists()) {
                DB::table('permissions')->insert(['id' => strtolower((string) Str::ulid()), 'key' => $key, 'scope' => $scope, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        foreach (self::ROLE_PERMISSIONS as $role => $permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertUsing(
                    ['role_id', 'permission_id', 'created_at'],
                    DB::table('roles as r')
                        ->crossJoin('permissions as p')
                        ->where('r.key', $role)
                        ->where('p.key', $permission)
                        ->whereNotExists(fn ($query) => $query->selectRaw('1')
                            ->from('role_permissions as rp')
                            ->whereColumn('rp.role_id', 'r.id')
                            ->whereColumn('rp.permission_id', 'p.id'))
                        ->selectRaw('r.id, p.id, ?', [$now]),
                );
            }
        }
    }

    /**
     * Removes only the rows this migration added. Fails (restrict foreign
     * keys) while any grant references these permissions. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys(self::PERMISSIONS))->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
