<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 5 access catalog, mirrored by RoleKey, PermissionKey and FeatureKey
 * (D-211): instructors view their own classes' insights and manage class
 * checks; Institute Admins see the aggregated learning overview and oversee
 * class checks; students take class checks. `class_insights` and
 * `assessments` gate them and are off by default; none is core or
 * delegable.
 *
 * Additive and idempotent: existing roles, permissions and assignments are
 * never changed.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'institute.class_insights.view' => 'institute',
        'institute.learning_overview.view' => 'institute',
        'institute.assessments.manage' => 'institute',
        'institute.assessments.oversee' => 'institute',
        'institute.assessments.take' => 'institute',
    ];

    private const ROLE_PERMISSIONS = [
        'instructor' => ['institute.class_insights.view', 'institute.assessments.manage'],
        'institute_admin' => ['institute.learning_overview.view', 'institute.assessments.oversee'],
        'student' => ['institute.assessments.take'],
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
     * keys) while grants reference them. Never run against vth_platform
     * (fix-forward only).
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys(self::PERMISSIONS))->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
