<?php

/*
| The Phase 4 authorization matrix (spec §4.4, §4.2, §4.3, §4.5): every
| learner route L1–L16 answered for every actor with the expected status
| and code. Actors refused before any record is read (guests, other
| institutes, a paused feature, suspended memberships and accounts, a
| required password change, read-only tokens, instructors, admins, content
| staff and guardians) are checked on all sixteen routes against one
| world; the student's own cells run the real flow; the guardian's card is
| checked for every link state. A temporary password just reissued blocks
| every learner route, and once the student changed it and learned, the
| reissue is refused (the D-165 premise).
*/

require_once __DIR__.'/LearnerRouteHelpers.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('content_media');
    $this->w = p4RouteWorld();
});

dataset('actors refused before any record is read', [
    'guest',
    'student of another institute',
    'student with learning paused',
    'student whose membership is suspended',
    'student whose account is suspended',
    'student who must change the password',
    'student with an institute:read token',
    'instructor assigned to the class',
    'institute admin',
    'global admin',
    'content author',
    'content reviewer',
    'guardian of the child',
]);

it('answers every route L1–L16 for the :dataset', function (string $actor) {
    $w = $this->w;
    $all = fn (int $status, ?string $code): array => p4MatrixExpectations(array_fill_keys(['reads', 'records', 'writes', 'guardian'], [$status, $code]));
    $notFound = [404, 'resource.not_found'];
    $forbidden = [403, 'auth.forbidden'];
    $learner = fn (array $answer): array => p4MatrixExpectations(['reads' => $answer, 'records' => $answer, 'writes' => $answer]);

    [$who, $expected] = match ($actor) {
        'guest' => [null, $all(401, 'auth.unauthenticated')],
        'student of another institute' => [(function (): User {
            [$other] = readyInstitute('01822222222', '054321', 'অন্য বিদ্যালয়', 'Other School');

            return studentMemberOf($other, 'sp4elsewhere');
        })(), $learner($notFound)],
        'student with learning paused' => [(function () use ($w): User {
            p4EnableLearning($w['institute'], $w['admin'], false);

            return $w['student'];
        })(), $learner([403, 'institute.feature_disabled'])],
        'student whose membership is suspended' => [(function () use ($w): User {
            membershipOf($w['student'], $w['institute'])->forceFill(['status' => MembershipStatus::Suspended])->save();

            return $w['student'];
        })(), $learner([403, 'institute.membership_inactive'])],
        'student whose account is suspended' => [tap($w['student'], fn (User $user) => $user->forceFill(['status' => AccountStatus::Suspended])->save()),
            $all(403, 'auth.account_suspended')],
        'student who must change the password' => [tap($w['student'], fn (User $user) => $user->forceFill(['must_change_password' => true])->save()),
            $all(403, 'auth.password_change_required')],
        'student with an institute:read token' => [p4MatrixToken($this, 'sp4learner', 'username', ['institute:read']),
            p4MatrixExpectations(['reads' => [200, null], 'records' => [200, null], 'writes' => $forbidden])],
        'instructor assigned to the class' => [(function () use ($w): User {
            [$teacher, $membership] = instructorMember($w['institute']);
            assignmentFor($w['section'], $w['classSubject'], $membership, $w['admin'], ['status' => InstructorAssignmentStatus::Active]);

            return $teacher;
        })(), p4MatrixExpectations(['reads' => $forbidden, 'records' => $forbidden, 'writes' => $forbidden, 'guardian' => $notFound])],
        'institute admin' => [$w['admin'], p4MatrixExpectations(['reads' => $forbidden, 'records' => $forbidden, 'writes' => $forbidden, 'guardian' => $notFound])],
        'global admin' => [globalAdmin('ga@example.com'), $all(404, 'resource.not_found')],
        'content author' => [$w['author'], $all(404, 'resource.not_found')],
        'content reviewer' => [$w['reviewer'], $all(404, 'resource.not_found')],
        'guardian of the child' => [(function () use ($w): User {
            $guardian = guardianUser();
            guardianLinkFor($guardian, $w['student'], $w['institute']);

            return $guardian;
        })(), p4MatrixExpectations(['reads' => $notFound, 'records' => $notFound, 'writes' => $notFound, 'guardian' => [200, null]])],
    };

    p4MatrixCheck($this, $w, $who, $expected, $actor);

    // Nothing a refused actor sent was written.
    expect(DB::table('learning_runs')->count())->toBe(3)
        ->and(DB::table('learning_remediations')->count())->toBe(1)
        ->and(DB::table('learning_responses')->count())->toBe(0)
        ->and(DB::table('learning_confusions')->count())->toBe(0);
})->with('actors refused before any record is read');

it('lets the student with a current enrolment use every learner route, and never reach another student\'s run or walk', function () {
    $w = $this->w;
    // The raw walk's root is taken by the flow's own start: leave the raw one first.
    DB::table('learning_remediations')->where('id', $w['walk'])->update(['status' => 'abandoned', 'resolution' => 'left', 'ended_at' => learningStamp(),
        'current_learning_concept_id' => null, 'current_action' => null, 'current_depth' => null, 'current_attempt' => null]);
    $send = fn (string $route, array $replace = []): TestResponse => p4MatrixSend($this, $w['student'], p4MatrixRoutes([...$w, ...$replace])[$route]);

    foreach (['L1', 'L2', 'L3', 'L16', 'L6', 'L10', 'L12'] as $route) {
        $send($route)->assertOk();
    }

    $runId = $send('L4')->assertCreated()->json('data.id');
    $send('L7', ['run' => $runId])->assertOk();
    $question = $send('L8', ['run' => $runId])->assertOk()->json('data.round.questions.0');
    p4MatrixSend($this, $w['student'], ['POST', p4Path($w, "/runs/{$runId}/answers"), ['request_key' => learningKey(), 'run_question_id' => $question['id'], ...p4AnswerFor($question)]])->assertOk();
    $send('L5')->assertCreated();
    $walk = $send('L11')->assertCreated()->json('data.id');
    $send('L12', ['walk' => $walk])->assertOk();
    $send('L13', ['walk' => $walk])->assertCreated();
    $send('L14', ['walk' => $walk])->assertOk();
    $send('L15')->assertNotFound();

    // Another student of the same class: the first student's run and walk are 404, on reads and writes.
    $other = studentMemberOf($w['institute'], 'sp4classmate');
    enrollmentFor($w['section'], membershipOf($other, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    $routes = p4MatrixRoutes([...$w, 'walk' => $walk]);

    foreach (['L6', 'L7', 'L8', 'L9', 'L10', 'L12', 'L13', 'L14'] as $route) {
        p4MatrixSend($this, $other, $routes[$route])->assertNotFound();
    }

    foreach (['L1', 'L2', 'L3', 'L16'] as $route) {
        p4MatrixSend($this, $other, $routes[$route])->assertOk();
    }
});

it('answers a student of this institute with only a planned or an ended enrolment', function (string $status) {
    $w = $this->w;
    $w['enrollment']->forceFill(['status' => EnrollmentStatus::from($status), ...($status === 'completed' ? ['ended_at' => now()] : [])])->save();

    p4MatrixCheck($this, $w, $w['student'], p4MatrixExpectations(['records' => [404, 'resource.not_found'], 'writes' => [404, 'resource.not_found'], 'guardian' => [404, null]]), $status);

    foreach (P4_MATRIX_READS as $route) {
        $response = p4MatrixSend($this, $w['student'], p4MatrixRoutes($w)[$route])->assertOk();

        if ($route !== 'L16') {
            $response->assertJsonPath('data.current_class', null);
        }
    }

    expect(DB::table('learning_runs')->count())->toBe(3)->and(DB::table('learning_remediations')->count())->toBe(1);
})->with(['planned', 'completed']);

it('answers the guardian\'s card for every link state', function () {
    $w = $this->w;
    $card = fn (User|string $guardian): TestResponse => p4MatrixSend($this, $guardian, p4MatrixRoutes($w)['L15']);

    $verified = guardianUser('01911111111');
    guardianLinkFor($verified, $w['student'], $w['institute']);
    $card($verified)->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.paused', false);

    // learning paused at the link institute: still 200, paused.
    p4EnableLearning($w['institute'], $w['admin'], false);
    $card($verified)->assertOk()->assertJsonPath('data.paused', true);
    p4EnableLearning($w['institute'], $w['admin']);

    foreach ([
        ['01922222222', GuardianLinkStatus::PendingGuardianAcceptance, ['verified_at' => null]],
        ['01933333333', GuardianLinkStatus::Rejected, ['verified_at' => null, 'decided_at' => now()]],
        ['01944444444', GuardianLinkStatus::Revoked, ['revoked_at' => now()]],
    ] as [$phone, $status, $state]) {
        $guardian = guardianUser($phone);
        guardianLinkFor($guardian, $w['student'], $w['institute'], ['status' => $status, ...$state]);
        $card($guardian)->assertNotFound();
    }

    // A token without guardian:read.
    $card(p4MatrixToken($this, '01911111111', 'phone', ['guardian:write']))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    // The child's membership suspended.
    membershipOf($w['student'], $w['institute'])->forceFill(['status' => MembershipStatus::Suspended])->save();
    $card($verified)->assertForbidden()->assertJsonPath('code', 'guardian_link.inactive');
    membershipOf($w['student'], $w['institute'])->forceFill(['status' => MembershipStatus::Active])->save();

    // The child current elsewhere, or not enrolled at all: available false.
    $w['enrollment']->forceFill(['status' => EnrollmentStatus::Completed, 'ended_at' => now()])->save();
    $card($verified)->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.subjects', []);
    p4Transfer($w, '01866666666', '012350');
    $card($verified)->assertOk()->assertJsonPath('data.available', false);
});

it('refuses every learner route while a reissued temporary password is unchanged, and refuses a reissue once the student learned', function () {
    $w = $this->w;
    $created = createStudentAccountVia(actAs($this, $w['admin']), $w['institute'])->assertCreated();
    $student = UserIdentity::query()->where('identifier', $created->json('data.username'))->sole()->user;
    $membership = InstituteMembership::query()->findOrFail($created->json('data.membership.id'));
    enrollmentFor($w['section'], $membership, $w['admin'], ['status' => EnrollmentStatus::Active]);
    $reissue = fn (): TestResponse => actAs($this, $w['admin'])
        ->postJson(institutePath($w['institute'], "/memberships/{$membership->id}/temporary-password"), ['current_password' => UserFactory::PASSWORD]);

    $temporary = $reissue()->assertOk()->json('data.credentials.temporary_password');
    expect($student->refresh()->must_change_password)->toBeTrue();

    $mine = [...$w, 'student' => $student];
    p4MatrixCheck($this, $mine, $student, p4MatrixExpectations([
        'reads' => [403, 'auth.password_change_required'], 'records' => [403, 'auth.password_change_required'], 'writes' => [403, 'auth.password_change_required'],
    ]), 'reissued student');

    // The first password change, then a learning run.
    actAs($this, $student->refresh())->putJson('/api/v1/me/password', [
        'current_password' => $temporary, 'password' => 'my own long pass phrase', 'password_confirmation' => 'my own long pass phrase',
    ])->assertOk();
    p4StartLesson($this, [...$w, 'student' => $student->refresh()])->assertCreated();

    $reissue()->assertStatus(409)->assertJsonPath('code', 'student_account.temporary_password_unavailable');
    expect(DB::table('learning_runs')->where('student_user_id', $student->id)->count())->toBe(1);
});

it('keeps instructors and admins away from learner data even with an institute:read token', function () {
    $w = $this->w;
    $token = issueTokenFor($this, '01811111111', ['institute:read', 'institute:write']);

    p4MatrixCheck($this, $w, $token, p4MatrixExpectations(['reads' => [403, 'auth.forbidden'], 'records' => [403, 'auth.forbidden'], 'writes' => [403, 'auth.forbidden']]), 'admin token');
    expect(RoleKey::Student->baseline())->toContain(PermissionKey::InstituteLearningUse);
});
