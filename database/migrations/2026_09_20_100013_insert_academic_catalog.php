<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 2 catalog, mirrored by PermissionKey, RoleKey and FeatureKey:
 *
 * - NCTB Class 3 with Bangla, English and Mathematics (all compulsory).
 * - Global Admins view the academic catalog.
 * - Institute Admins view and manage academic structure, enrollments and
 *   instructor assignments; Instructors view their assigned classes.
 *
 * Additive and idempotent: existing catalog rows and assignments never change.
 */
return new class extends Migration
{
    private const LEVELS = [
        'nctb_class_3' => ['board' => 'nctb', 'level_number' => 3, 'name' => 'তৃতীয় শ্রেণি', 'name_en' => 'Class 3', 'sort_order' => 3],
    ];

    private const SUBJECTS = [
        'bangla' => ['name' => 'বাংলা', 'name_en' => 'Bangla', 'sort_order' => 1],
        'english' => ['name' => 'ইংরেজি', 'name_en' => 'English', 'sort_order' => 2],
        'mathematics' => ['name' => 'গণিত', 'name_en' => 'Mathematics', 'sort_order' => 3],
    ];

    private const LEVEL_SUBJECTS = [
        'nctb_class_3' => ['bangla', 'english', 'mathematics'],
    ];

    private const PERMISSIONS = [
        'platform.academic_catalog.view' => 'platform',
        'institute.academic_structure.view' => 'institute',
        'institute.academic_structure.manage' => 'institute',
        'institute.enrollments.view' => 'institute',
        'institute.enrollments.manage' => 'institute',
        'institute.instructor_assignments.view' => 'institute',
        'institute.instructor_assignments.manage' => 'institute',
        'institute.assigned_classes.view' => 'institute',
    ];

    private const ROLE_PERMISSIONS = [
        'global_admin' => ['platform.academic_catalog.view'],
        'institute_admin' => [
            'institute.academic_structure.view',
            'institute.academic_structure.manage',
            'institute.enrollments.view',
            'institute.enrollments.manage',
            'institute.instructor_assignments.view',
            'institute.instructor_assignments.manage',
        ],
        'instructor' => ['institute.assigned_classes.view'],
    ];

    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $id = fn (): string => strtolower((string) Str::ulid());

        foreach (self::LEVELS as $key => $level) {
            if (! DB::table('academic_levels')->where('key', $key)->exists()) {
                DB::table('academic_levels')->insert(['id' => $id(), 'key' => $key, ...$level, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        foreach (self::SUBJECTS as $key => $subject) {
            if (! DB::table('subjects')->where('key', $key)->exists()) {
                DB::table('subjects')->insert(['id' => $id(), 'key' => $key, ...$subject, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        foreach (self::LEVEL_SUBJECTS as $levelKey => $subjectKeys) {
            $levelId = DB::table('academic_levels')->where('key', $levelKey)->value('id');

            foreach ($subjectKeys as $order => $subjectKey) {
                $subjectId = DB::table('subjects')->where('key', $subjectKey)->value('id');

                if (! DB::table('academic_level_subjects')->where('academic_level_id', $levelId)->where('subject_id', $subjectId)->exists()) {
                    DB::table('academic_level_subjects')->insert([
                        'id' => $id(), 'academic_level_id' => $levelId, 'subject_id' => $subjectId, 'is_compulsory' => true,
                        'sort_order' => $order + 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }

        foreach (self::PERMISSIONS as $key => $scope) {
            if (! DB::table('permissions')->where('key', $key)->exists()) {
                DB::table('permissions')->insert(['id' => $id(), 'key' => $key, 'scope' => $scope, 'created_at' => $now, 'updated_at' => $now]);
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
     * keys) while institute records reference the catalog. Never run against
     * vth_platform (fix-forward only).
     */
    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', array_keys(self::PERMISSIONS))->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        $levelIds = DB::table('academic_levels')->whereIn('key', array_keys(self::LEVELS))->pluck('id');
        DB::table('academic_level_subjects')->whereIn('academic_level_id', $levelIds)->delete();
        DB::table('academic_levels')->whereIn('id', $levelIds)->delete();
        DB::table('subjects')->whereIn('key', array_keys(self::SUBJECTS))->delete();
    }
};
