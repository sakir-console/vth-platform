<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Catalog data for Phase 1D-A: the Global Admin and Institute Admin roles and
 * their baseline permissions.
 *
 * The catalog is written out literally so this migration never changes when
 * the code catalog grows; later changes are new migrations. Every statement
 * is idempotent (existing keys and links are left untouched) and safe to
 * preview with --pretend. AccessCatalogTest keeps it equal to
 * App\Modules\IdentityAccess\Access\RoleKey and PermissionKey.
 */
return new class extends Migration
{
    private const ROLES = [
        'global_admin' => 'platform',
        'institute_admin' => 'institute',
    ];

    private const PERMISSIONS = [
        'platform.institute_applications.view' => 'platform',
        'platform.institute_applications.request_information' => 'platform',
        'platform.institute_applications.decide' => 'platform',
        'platform.institute_application_documents.view' => 'platform',
        'platform.institutes.view' => 'platform',
        'institute.profile.view' => 'institute',
        'institute.memberships.view' => 'institute',
        'institute.application_history.view' => 'institute',
        'institute.setup.complete' => 'institute',
    ];

    private const ROLE_PERMISSIONS = [
        'global_admin' => [
            'platform.institute_applications.view',
            'platform.institute_applications.request_information',
            'platform.institute_applications.decide',
            'platform.institute_application_documents.view',
            'platform.institutes.view',
        ],
        'institute_admin' => [
            'institute.profile.view',
            'institute.memberships.view',
            'institute.application_history.view',
            'institute.setup.complete',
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

    public function down(): void
    {
        $roleIds = DB::table('roles')->whereIn('key', array_keys(self::ROLES))->select('id');

        DB::table('role_permissions')->whereIn('role_id', $roleIds)->delete();
        DB::table('permissions')->whereIn('key', array_keys(self::PERMISSIONS))->delete();
        DB::table('roles')->whereIn('key', array_keys(self::ROLES))->delete();
    }
};
