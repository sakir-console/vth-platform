<?php

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\Institute\Access\EffectivePermissions;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstitutePermissionMap;

function role(RoleKey $role, ?array $defaults = null): array
{
    return ['role' => $role, 'defaults' => $defaults ?? $role->baseline()];
}

function allFeatures(): array
{
    return FeatureKey::cases();
}

it('never grants core permissions to Students or Instructors, even with grants and every feature enabled', function (RoleKey $role) {
    $forbidden = [
        PermissionKey::InstituteMembershipsView,
        PermissionKey::InstituteSetupComplete,
        PermissionKey::InstituteApplicationHistoryView,
        PermissionKey::InstituteInstructorPermissionsView,
        PermissionKey::InstituteInstructorPermissionsManage,
    ];

    $access = EffectivePermissions::compute([role($role)], $forbidden, allFeatures());

    expect(array_map(fn ($p) => $p->value, $access->permissions))->toBe(collect($role->baseline())->map->value->sort()->values()->all())
        ->and(array_intersect(array_map(fn ($p) => $p->value, $access->permissions), array_map(fn ($p) => $p->value, $forbidden)))->toBe([]);
})->with([RoleKey::Student, RoleKey::Instructor]);

it('drops role defaults outside the role ceiling', function () {
    $access = EffectivePermissions::compute(
        [role(RoleKey::Instructor, [PermissionKey::InstituteInstructorWorkspaceView, PermissionKey::InstituteMembershipsView, PermissionKey::InstituteInstructorApplicationsDecide])],
        [],
        allFeatures(),
    );

    expect($access->permissions)->toBe([PermissionKey::InstituteInstructorWorkspaceView]);
});

it('adds only grants within the delegation ceiling', function () {
    $access = EffectivePermissions::compute(
        [role(RoleKey::Instructor)],
        [
            PermissionKey::InstituteInstructorApplicationsView,
            PermissionKey::InstituteInstructorApplicationsRequestInformation,
            PermissionKey::InstituteProfileView,
            PermissionKey::InstituteInstructorApplicationsDecide,
            PermissionKey::InstituteStudentApplicationsView,
            PermissionKey::InstituteGuardianLinksView,
            PermissionKey::InstituteInstructorCredentialsReissue,
        ],
        allFeatures(),
    );

    expect(array_map(fn ($p) => $p->value, $access->permissions))->toBe([
        'institute.assessments.manage',
        'institute.assigned_classes.view',
        'institute.assigned_content.view',
        'institute.class_insights.view',
        'institute.instructor_applications.request_information',
        'institute.instructor_applications.view',
        'institute.instructor_workspace.view',
        'institute.profile.view',
    ]);
});

it('ignores grants for a membership whose roles cannot receive them', function () {
    $access = EffectivePermissions::compute([role(RoleKey::Student)], [PermissionKey::InstituteInstructorApplicationsView, PermissionKey::InstituteProfileView], allFeatures());

    expect($access->permissions)->toBe([PermissionKey::InstituteAssessmentsTake, PermissionKey::InstituteLearningUse, PermissionKey::InstituteStudentWorkspaceView]);
});

it('pauses permissions of disabled features and keeps core ones', function () {
    $access = EffectivePermissions::compute(
        [role(RoleKey::Instructor)],
        [PermissionKey::InstituteInstructorApplicationsView, PermissionKey::InstituteProfileView],
        [FeatureKey::StudentOnboarding, FeatureKey::GuardianLinks, FeatureKey::Academics, FeatureKey::ContentLibrary, FeatureKey::Learning, FeatureKey::ClassInsights, FeatureKey::Assessments],
    );

    expect($access->permissions)->toBe([
        PermissionKey::InstituteAssessmentsManage, PermissionKey::InstituteAssignedClassesView, PermissionKey::InstituteAssignedContentView,
        PermissionKey::InstituteClassInsightsView, PermissionKey::InstituteInstructorWorkspaceView, PermissionKey::InstituteProfileView,
    ])
        ->and($access->paused)->toBe([PermissionKey::InstituteInstructorApplicationsView])
        ->and($access->disabledFeatures)->toBe([FeatureKey::InstructorOnboarding]);
});

it('fails closed for a permission that is neither core nor in a feature', function () {
    $access = EffectivePermissions::compute(
        [role(RoleKey::InstituteAdmin)],
        [],
        allFeatures(),
        isCore: fn (PermissionKey $permission): bool => $permission === PermissionKey::InstituteProfileView,
        featureOf: fn (PermissionKey $permission): ?FeatureKey => null,
    );

    expect($access->permissions)->toBe([PermissionKey::InstituteProfileView])
        ->and($access->paused)->toBe([]);
});

it('unions role-authorised sets, so removing an Instructor grant keeps access another role authorises', function () {
    $roles = [role(RoleKey::InstituteAdmin), role(RoleKey::Instructor)];
    $withGrant = EffectivePermissions::compute($roles, [PermissionKey::InstituteInstructorApplicationsView], allFeatures());
    $withoutGrant = EffectivePermissions::compute($roles, [], allFeatures());

    expect($withoutGrant->permissions)->toBe($withGrant->permissions)
        ->and($withoutGrant->permissions)->toContain(PermissionKey::InstituteInstructorApplicationsView, PermissionKey::InstituteInstructorWorkspaceView);
});

it('ignores platform and account roles', function (RoleKey $role) {
    expect(EffectivePermissions::compute([role($role)], [], allFeatures())->permissions)->toBe([]);
})->with([RoleKey::GlobalAdmin, RoleKey::ContentAuthor, RoleKey::ContentReviewer, RoleKey::Guardian]);

it('maps every institute permission to exactly one of core or a single feature', function () {
    foreach (PermissionKey::cases() as $permission) {
        if ($permission->scope() !== AccessScope::Institute) {
            continue;
        }

        $features = array_filter(FeatureKey::cases(), fn (FeatureKey $feature) => in_array($permission, $feature->permissions(), true));

        expect(count($features) + (InstitutePermissionMap::isCore($permission) ? 1 : 0))->toBe(1, $permission->value);
    }
});

it('declares an explicit default for every feature and enables the current ones', function () {
    expect(array_map(fn (FeatureKey $feature) => [$feature->value, $feature->defaultEnabled()], FeatureKey::cases()))->toBe([
        ['instructor_onboarding', true],
        ['student_onboarding', true],
        ['guardian_links', true],
        ['academics', true],
        ['content_library', true],
        ['learning', false],
        ['class_insights', false],
        ['assessments', false],
    ]);
});

it('maps each Phase 5 permission to exactly its feature, never core and never delegable', function () {
    $expected = [
        [PermissionKey::InstituteClassInsightsView, FeatureKey::ClassInsights],
        [PermissionKey::InstituteLearningOverviewView, FeatureKey::ClassInsights],
        [PermissionKey::InstituteAssessmentsManage, FeatureKey::Assessments],
        [PermissionKey::InstituteAssessmentsOversee, FeatureKey::Assessments],
        [PermissionKey::InstituteAssessmentsTake, FeatureKey::Assessments],
    ];

    foreach ($expected as [$permission, $feature]) {
        $features = array_values(array_filter(FeatureKey::cases(), fn (FeatureKey $candidate) => in_array($permission, $candidate->permissions(), true)));

        expect($features)->toBe([$feature], $permission->value)
            ->and($permission->scope())->toBe(AccessScope::Institute)
            ->and(InstitutePermissionMap::isCore($permission))->toBeFalse();

        foreach (RoleKey::cases() as $role) {
            expect($role->delegable())->not->toContain($permission);
        }
    }

    expect(FeatureKey::ClassInsights->permissions())->toBe([PermissionKey::InstituteClassInsightsView, PermissionKey::InstituteLearningOverviewView])
        ->and(FeatureKey::Assessments->permissions())->toBe([PermissionKey::InstituteAssessmentsManage, PermissionKey::InstituteAssessmentsOversee, PermissionKey::InstituteAssessmentsTake]);
});

it('leaves every effective list unchanged while both Phase 5 features are off, pausing only the new keys', function (RoleKey $role, array $paused) {
    $defaults = array_values(array_filter(FeatureKey::cases(), fn (FeatureKey $feature) => ! in_array($feature, [FeatureKey::ClassInsights, FeatureKey::Assessments], true)));
    $phase5 = [
        PermissionKey::InstituteClassInsightsView, PermissionKey::InstituteLearningOverviewView, PermissionKey::InstituteAssessmentsManage,
        PermissionKey::InstituteAssessmentsOversee, PermissionKey::InstituteAssessmentsTake,
    ];
    $access = EffectivePermissions::compute([role($role)], [], $defaults);
    $before = array_values(array_filter($role->baseline(), fn (PermissionKey $permission) => ! in_array($permission, $phase5, true)));

    expect(collect($access->permissions)->map->value->all())->toBe(collect($before)->map->value->sort()->values()->all())
        ->and(collect($access->paused)->map->value->all())->toBe($paused)
        ->and($access->disabledFeatures)->toBe([FeatureKey::ClassInsights, FeatureKey::Assessments]);
})->with([
    'instructor' => [RoleKey::Instructor, ['institute.assessments.manage', 'institute.class_insights.view']],
    'institute admin' => [RoleKey::InstituteAdmin, ['institute.assessments.oversee', 'institute.learning_overview.view']],
    'student' => [RoleKey::Student, ['institute.assessments.take']],
]);

it('maps each Phase 3 institute permission to exactly the content library feature', function () {
    foreach ([PermissionKey::InstituteContentLibraryView, PermissionKey::InstituteAssignedContentView] as $permission) {
        $features = array_values(array_filter(FeatureKey::cases(), fn (FeatureKey $feature) => in_array($permission, $feature->permissions(), true)));

        expect($features)->toBe([FeatureKey::ContentLibrary], $permission->value)
            ->and(InstitutePermissionMap::isCore($permission))->toBeFalse()
            ->and(RoleKey::InstituteAdmin->delegable())->not->toContain($permission)
            ->and(RoleKey::Instructor->delegable())->not->toContain($permission);
    }

    expect(RoleKey::InstituteAdmin->baseline())->toContain(PermissionKey::InstituteContentLibraryView)
        ->and(RoleKey::Instructor->baseline())->toContain(PermissionKey::InstituteAssignedContentView)
        ->and(RoleKey::Instructor->ceiling())->toContain(PermissionKey::InstituteAssignedContentView);
});

it('keeps defaults and delegable permissions inside each role ceiling and delegates only option A', function () {
    foreach (RoleKey::cases() as $role) {
        foreach ([...$role->baseline(), ...$role->delegable()] as $permission) {
            expect(in_array($permission, $role->ceiling(), true))->toBeTrue("{$role->value}: {$permission->value}");
        }
    }

    expect(RoleKey::Instructor->delegable())->toBe([
        PermissionKey::InstituteProfileView,
        PermissionKey::InstituteInstructorApplicationsView,
        PermissionKey::InstituteInstructorApplicationsRequestInformation,
    ])->and(RoleKey::Student->delegable())->toBe([])
        ->and(RoleKey::InstituteAdmin->delegable())->toBe([]);
});
