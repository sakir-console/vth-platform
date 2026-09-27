<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 3 access catalog, mirrored by RoleKey, PermissionKey and FeatureKey:
 *
 * - Two platform roles for content staff: `content_author` and
 *   `content_reviewer` (one account may hold both).
 * - Global Admins view curricula and content (oversight only; no authoring
 *   or review) and view and manage content staff.
 * - Institute Admins view the institute's lesson library; Instructors view
 *   the published content of their own active assignments.
 *
 * Additive and idempotent: existing roles, permissions and assignments are
 * never changed.
 */
return new class extends Migration
{
    private const ROLES = ['content_author' => 'platform', 'content_reviewer' => 'platform'];

    private const PERMISSIONS = [
        'platform.curriculum.view' => 'platform', 'platform.curriculum.author' => 'platform', 'platform.curriculum.review' => 'platform',
        'platform.content.view' => 'platform', 'platform.content.author' => 'platform', 'platform.content.review' => 'platform',
        'platform.content_staff.view' => 'platform', 'platform.content_staff.manage' => 'platform',
        'institute.content_library.view' => 'institute', 'institute.assigned_content.view' => 'institute',
    ];

    private const ROLE_PERMISSIONS = [
        'global_admin' => ['platform.curriculum.view', 'platform.content.view', 'platform.content_staff.view', 'platform.content_staff.manage'],
        'content_author' => ['platform.curriculum.view', 'platform.curriculum.author', 'platform.content.view', 'platform.content.author'],
        'content_reviewer' => ['platform.curriculum.view', 'platform.curriculum.review', 'platform.content.view', 'platform.content.review'],
        'institute_admin' => ['institute.content_library.view'],
        'instructor' => ['institute.assigned_content.view'],
    ];

    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s');

        foreach (self::ROLES as $key => $scope) {
            if (! DB::table('roles')->where('key', $key)->exists()) {
                DB::table('roles')->insert(['id' => strtolower((string) Str::ulid()), 'key' => $key, 'scope' => $scope, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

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
     * keys) while assignments or grants reference them. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys(self::PERMISSIONS))->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        DB::table('roles')->whereIn('key', array_keys(self::ROLES))->delete();
    }
};
