<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 1D-C access catalog, mirrored by RoleKey and PermissionKey:
 *
 * - Student (institute scope): only the student's own workspace.
 * - Guardian (account scope, no membership): the guardian's own dashboard and
 *   the permission to view children, which is never sufficient on its own —
 *   every child request also needs an active, institute-verified link.
 * - Institute Admins: student application review, student and guardian
 *   account creation, separate student credential reissue, guardian link
 *   review.
 *
 * Additive and idempotent: existing roles, permissions and assignments are
 * never changed.
 */
return new class extends Migration
{
    private const ROLES = [
        'student' => 'institute',
        'guardian' => 'account',
    ];

    private const PERMISSIONS = [
        'institute.student_applications.view' => 'institute',
        'institute.student_applications.request_information' => 'institute',
        'institute.student_applications.decide' => 'institute',
        'institute.student_accounts.create' => 'institute',
        'institute.student_credentials.reissue' => 'institute',
        'institute.guardian_links.view' => 'institute',
        'institute.guardian_links.decide' => 'institute',
        'institute.guardian_accounts.create' => 'institute',
        'institute.student_workspace.view' => 'institute',
        'guardian.workspace.view' => 'account',
        'guardian.children.view' => 'account',
    ];

    private const ROLE_PERMISSIONS = [
        'institute_admin' => [
            'institute.student_applications.view',
            'institute.student_applications.request_information',
            'institute.student_applications.decide',
            'institute.student_accounts.create',
            'institute.student_credentials.reissue',
            'institute.guardian_links.view',
            'institute.guardian_links.decide',
            'institute.guardian_accounts.create',
        ],
        'student' => [
            'institute.student_workspace.view',
        ],
        'guardian' => [
            'guardian.workspace.view',
            'guardian.children.view',
        ],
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
     * keys) while any membership or account still holds these roles. Never
     * run against vth_platform (fix-forward only).
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys(self::PERMISSIONS))->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        DB::table('roles')->whereIn('key', array_keys(self::ROLES))->delete();
    }
};
