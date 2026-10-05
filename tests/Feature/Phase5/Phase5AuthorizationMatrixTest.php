<?php

/*
| The Phase 5 authorization matrix (spec §4.4, §4.2, §4.3, §4.5, D-211,
| D-212, D-233, D-234): every route of every column — TI (T1–T3), TR (T4,
| T5, T7, T12–T14, T16), TW (T6, T8–T11, T15), AO (O1, O2), SP (P1), SR (S1,
| S2), SW (S3–S5), GW (G1), SC (C1) — answered for every actor row with the
| expected status and code. Actors refused before any record is read run
| against all 26 routes of one world, and nothing they send is written;
| the scoping rows (another assignment, assessment or enrolment, a delivery
| or status that does not fit), the feature rows, the token rows and the
| actors whose own cells succeed run their own cases.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const P5M_COLUMNS = [
    'TI' => ['T1', 'T2', 'T3'],
    'TR' => ['T4', 'T5', 'T7', 'T12', 'T13', 'T14', 'T16'],
    'TW' => ['T6', 'T8', 'T9', 'T10', 'T11', 'T15'],
    'AO' => ['O1', 'O2'],
    'SP' => ['P1'],
    'SR' => ['S1', 'S2'],
    'SW' => ['S3', 'S4', 'S5'],
    'GW' => ['G1'],
    'SC' => ['C1'],
];

const P5M_WRITE_TABLES = ['assessments', 'assessment_items', 'assessment_attempts', 'assessment_answers', 'assessment_paper_sheets', 'assessment_paper_marks', 'learning_runs'];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $w = p5aWorld();
    $w['practice'] = p5PracticeVersionFor($w, $w['catalogue']['m1']);
    $w['inApp'] = p5aPublished($w);
    $w['paper'] = p5aPublished($w, ['delivery' => 'paper'], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    $w['draft'] = p5AssessmentFor($w);
    $w['draft2'] = p5AssessmentFor($w, ['delivery' => 'paper']);
    $w['guardian'] = guardianUser('01955555557');
    guardianLinkFor($w['guardian'], $w['student'], $w['institute']);
    $this->w = $w;
    $this->counts = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), array_combine(P5M_WRITE_TABLES, P5M_WRITE_TABLES));
});

if (! function_exists('p5mRoutes')) {
    /**
     * Every Phase 5 route as [method, uri, body], with the given ids.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, string>  $ids  overrides: assignment, enrollment, inApp, paper, draft, draft2, student
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    function p5mRoutes(array $w, array $ids = []): array
    {
        $ids = [
            'assignment' => $w['assignment']->id, 'enrollment' => $w['enrollment']->id, 'inApp' => $w['inApp']->id, 'paper' => $w['paper']->id,
            'draft' => $w['draft']->id, 'draft2' => $w['draft2']->id, 'student' => $w['student']->id, ...$ids,
        ];
        $t = institutePath($w['institute'], '/my-classes/'.$ids['assignment']);
        $s = institutePath($w['institute'], '/my-assessments');
        $m1 = $w['catalogue']['m1']->learning_misconception_id;
        $marks = array_map(fn ($item): array => ['item_id' => $item->id, 'no_answer' => true], p5aItems($w['paper']));
        $firstItem = p5aItems($w['inApp'])[0]->id;

        return [
            'T1' => ['GET', $t.'/insights', []],
            'T2' => ['GET', $t.'/insights/students/'.$ids['enrollment'], []],
            'T3' => ['GET', $t.'/misconceptions/'.$m1.'/practice-sheet', []],
            'T4' => ['GET', $t.'/question-bank', []],
            'T5' => ['GET', $t.'/assessments', []],
            'T6' => ['POST', $t.'/assessments', ['create_key' => learningKey(), 'title' => 'যুক্তবর্ণের ছোট যাচাই', 'delivery' => 'in_app']],
            'T7' => ['GET', $t.'/assessments/'.$ids['inApp'], []],
            'T8' => ['PUT', $t.'/assessments/'.$ids['draft'], [
                'version' => 1, 'title' => 'যুক্তবর্ণের ছোট যাচাই', 'delivery' => 'in_app', 'opens_on' => '2026-10-20', 'closes_on' => '2026-10-22',
                'question_ids' => [$w['q'][0]->id, $w['q'][1]->id, $w['q'][2]->id],
            ]],
            'T9' => ['POST', $t.'/assessments/'.$ids['draft'].'/publish', ['version' => 1]],
            'T10' => ['POST', $t.'/assessments/'.$ids['inApp'].'/close', ['version' => 1]],
            'T11' => ['POST', $t.'/assessments/'.$ids['draft2'].'/cancel', ['version' => 1]],
            'T12' => ['GET', $t.'/assessments/'.$ids['inApp'].'/results', []],
            'T13' => ['GET', $t.'/assessments/'.$ids['paper'].'/paper-sheets', []],
            'T14' => ['GET', $t.'/assessments/'.$ids['paper'].'/paper-sheets/'.$ids['enrollment'], []],
            'T15' => ['PUT', $t.'/assessments/'.$ids['paper'].'/paper-sheets/'.$ids['enrollment'], ['version' => null, 'absent' => false, 'marks' => $marks]],
            'T16' => ['GET', $t.'/assessments/'.$ids['inApp'].'/print?copy=questions', []],
            'O1' => ['GET', institutePath($w['institute'], '/oversight/learning'), []],
            'O2' => ['GET', institutePath($w['institute'], '/oversight/assessments'), []],
            'P1' => ['POST', institutePath($w['institute'], '/learning/class-subjects/'.$w['classSubject']->id.'/practice-runs'), ['request_key' => learningKey(), 'learning_misconception_id' => $m1]],
            'S1' => ['GET', $s, []],
            'S2' => ['GET', $s.'/'.$ids['inApp'], []],
            'S3' => ['POST', $s.'/'.$ids['inApp'].'/attempt', ['request_key' => learningKey()]],
            'S4' => ['POST', $s.'/'.$ids['inApp'].'/attempt/answers', ['request_key' => learningKey(), 'item_id' => $firstItem, 'option_key' => 1]],
            'S5' => ['POST', $s.'/'.$ids['inApp'].'/attempt/submit', ['request_key' => learningKey()]],
            'G1' => ['GET', '/api/v1/guardian/children/'.$ids['student'].'/weekly-summary', []],
            'C1' => ['GET', '/api/v1/admin/misconceptions?curriculum_id='.$w['curriculum']->id, []],
        ];
    }

    /**
     * Sends one request as a user with a browser session, with an API
     * token, or as nobody.
     *
     * @param  array{0: string, 1: string, 2: array<string, mixed>}  $route
     */
    function p5mSend(mixed $test, User|string|null $actor, array $route): TestResponse
    {
        [$method, $uri, $body] = $route;
        app('auth')->forgetGuards();

        if ($actor instanceof User) {
            $test->withoutToken();
            actAs($test, $actor->refresh());
        } elseif (is_string($actor)) {
            $test->withToken($actor);
        } else {
            $test->withoutToken();
        }

        return $test->json($method, $uri, $body);
    }

    /**
     * The expected [status, code, feature] per route from §4.4 columns; a
     * column left out is not checked ("—"), a route given by name overrides
     * its column.
     *
     * @param  array<string, array{0: int, 1?: string|null, 2?: string|null}>  $cells
     * @return array<string, array{0: int, 1: string|null, 2: string|null}>
     */
    function p5mExpect(array $cells): array
    {
        $expected = [];

        foreach ($cells as $cell => $answer) {
            foreach (P5M_COLUMNS[$cell] ?? [$cell] as $route) {
                $expected[$route] = [$answer[0], $answer[1] ?? null, $answer[2] ?? null];
            }
        }

        return $expected;
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, array{0: int, 1: string|null, 2: string|null}>  $expected
     * @param  array<string, string>  $ids
     */
    function p5mCheck(mixed $test, array $w, User|string|null $actor, array $expected, string $label, array $ids = []): void
    {
        $routes = p5mRoutes($w, $ids);

        foreach ($expected as $route => [$status, $code, $feature]) {
            $response = p5mSend($test, $actor, $routes[$route]);
            expect($response->getStatusCode())->toBe($status, "{$route} as {$label}: expected {$status}, got {$response->getStatusCode()} ".substr((string) $response->getContent(), 0, 300));

            if ($code !== null) {
                expect($response->json('code'))->toBe($code, "{$route} as {$label}");
            }

            if ($feature !== null) {
                expect($response->json('feature'))->toBe($feature, "{$route} as {$label}");
            }
        }
    }

    /**
     * A signed-in API token.
     *
     * @param  list<string>  $abilities
     */
    function p5mToken(mixed $test, string $identifier, string $mode, array $abilities): string
    {
        app('auth')->forgetGuards();

        return $test->withoutToken()
            ->postJson('/api/v1/auth/tokens', [...signInPayload($identifier, null, $mode), 'device_name' => 'Phone', 'abilities' => $abilities])
            ->assertCreated()
            ->json('data.token');
    }
}

dataset('actors refused before any record is read', [
    'guest',
    'instructor of another institute',
    'student of another institute',
    'instructor whose membership is suspended',
    'instructor whose account is suspended',
    'instructor who must change the password',
    'student whose account is suspended',
    'institute admin',
    'student of the section',
    'guardian of the child',
    'global admin',
    'content author',
    'content reviewer',
    'instructor with an institute:read token',
    'institute admin with an institute:read token',
]);

it('answers every Phase 5 route for the :dataset and writes nothing', function (string $actor) {
    $w = $this->w;
    $before = ($this->counts)();
    $everywhere = fn (int $status, string $code): array => p5mExpect(array_fill_keys(array_keys(P5M_COLUMNS), [$status, $code]));
    $notFound = [404, 'resource.not_found'];
    $forbidden = [403, 'auth.forbidden'];
    $institute = ['TI' => $notFound, 'TR' => $notFound, 'TW' => $notFound, 'AO' => $notFound, 'SP' => $notFound, 'SR' => $notFound, 'SW' => $notFound];

    [$who, $expected] = match ($actor) {
        'guest' => [null, $everywhere(401, 'auth.unauthenticated')],
        'instructor of another institute' => [(function (): User {
            [$other] = readyInstitute('01822222255', '054355', 'অন্য বিদ্যালয়', 'Other School');

            return instructorMember($other, '01977777766')[0];
        })(), p5mExpect($institute)],
        'student of another institute' => [(function (): User {
            [$other] = readyInstitute('01822222255', '054355', 'অন্য বিদ্যালয়', 'Other School');

            return studentMemberOf($other, 'sp5elsewhere');
        })(), p5mExpect($institute)],
        'instructor whose membership is suspended' => [tap($w['instructor'], fn () => $w['instructorMembership']->forceFill(['status' => MembershipStatus::Suspended])->save()),
            p5mExpect(array_fill_keys(['TI', 'TR', 'TW', 'AO', 'SP', 'SR', 'SW'], [403, 'institute.membership_inactive']))],
        'instructor whose account is suspended' => [tap($w['instructor'], fn (User $user) => $user->forceFill(['status' => AccountStatus::Suspended])->save()), $everywhere(403, 'auth.account_suspended')],
        'instructor who must change the password' => [tap($w['instructor'], fn (User $user) => $user->forceFill(['must_change_password' => true])->save()), $everywhere(403, 'auth.password_change_required')],
        'student whose account is suspended' => [tap($w['student'], fn (User $user) => $user->forceFill(['status' => AccountStatus::Suspended])->save()), $everywhere(403, 'auth.account_suspended')],
        'institute admin' => [$w['admin'], p5mExpect(['TI' => $forbidden, 'TR' => $forbidden, 'TW' => $forbidden, 'SP' => $forbidden, 'SR' => $forbidden, 'SW' => $forbidden, 'GW' => $notFound, 'SC' => $forbidden])],
        'student of the section' => [$w['student'], p5mExpect(['TI' => $forbidden, 'TR' => $forbidden, 'TW' => $forbidden, 'AO' => $forbidden, 'GW' => $notFound, 'SC' => $forbidden])],
        'guardian of the child' => [$w['guardian'], p5mExpect([...$institute, 'SC' => $forbidden])],
        'global admin' => [$w['globalAdmin'], p5mExpect([...$institute, 'GW' => $notFound])],
        'content author' => [$w['author'], p5mExpect([...$institute, 'GW' => $notFound])],
        'content reviewer' => [$w['reviewer'], p5mExpect([...$institute, 'GW' => $notFound])],
        'instructor with an institute:read token' => [p5mToken($this, '01977777755', 'phone', ['institute:read']), p5mExpect([
            'T1' => $forbidden, 'T2' => $forbidden, 'T3' => [200], 'T4' => [200], 'T5' => [200], 'T7' => [200], 'T16' => [200],
            'T12' => $forbidden, 'T13' => $forbidden, 'T14' => $forbidden, 'TW' => $forbidden,
        ])],
        'institute admin with an institute:read token' => [p5mToken($this, '01811111155', 'phone', ['institute:read']), p5mExpect(['AO' => [200]])],
    };

    p5mCheck($this, $w, $who, $expected, $actor);

    expect(($this->counts)())->toBe($before);
})->with('actors refused before any record is read');

it('serves the instructor of the assignment every teacher route, in the browser session', function () {
    $w = $this->w;
    $as = $w['instructor'];
    $send = fn (string $route, array $body = []) => p5mSend($this, $as, [p5mRoutes($w)[$route][0], p5mRoutes($w)[$route][1], [...p5mRoutes($w)[$route][2], ...$body]]);

    foreach (['T1', 'T2', 'T3', 'T4', 'T5', 'T7', 'T12', 'T13', 'T14', 'T16'] as $route) {
        $send($route)->assertOk();
    }

    $send('T6')->assertCreated();
    $saved = $send('T8')->assertOk()->json('data');
    $send('T9', ['version' => $saved['version']])->assertOk();
    $send('T10')->assertOk();
    $send('T11')->assertOk();
    $send('T15')->assertOk();

    p5mCheck($this, $w, $as, p5mExpect(['AO' => [403, 'auth.forbidden'], 'SP' => [403, 'auth.forbidden'], 'SR' => [403, 'auth.forbidden'], 'SW' => [403, 'auth.forbidden'], 'GW' => [404], 'SC' => [403, 'auth.forbidden']]), 'instructor');
});

it('serves an instructor token with institute:read and institute:write everything but child-level data (D-233)', function () {
    $w = $this->w;
    $token = p5mToken($this, '01977777755', 'phone', ['institute:read', 'institute:write']);
    $forbidden = [403, 'auth.forbidden'];

    p5mCheck($this, $w, $token, p5mExpect([
        'T1' => $forbidden, 'T2' => $forbidden, 'T12' => $forbidden, 'T13' => $forbidden, 'T14' => $forbidden, 'T15' => $forbidden,
        'T3' => [200], 'T4' => [200], 'T5' => [200], 'T7' => [200], 'T16' => [200],
    ]), 'instructor token');
    expect(DB::table('assessment_paper_sheets')->count())->toBe(0);

    $routes = p5mRoutes($w);
    p5mSend($this, $token, $routes['T6'])->assertCreated();
    $saved = p5mSend($this, $token, $routes['T8'])->assertOk()->json('data');
    p5mSend($this, $token, [...$routes['T9'], 2 => ['version' => $saved['version']]])->assertOk();
    p5mSend($this, $token, $routes['T10'])->assertOk();
    p5mSend($this, $token, $routes['T11'])->assertOk();
});

it('answers 404 for an assignment that is another instructor\'s, ended, planned or in a closed session', function (string $case) {
    $w = $this->w;
    $ids = [];

    if ($case === 'another instructor\'s') {
        [, $membership] = instructorMember($w['institute'], '01977777788');
        $ids['assignment'] = assignmentFor($w['section'], $w['classSubject'], $membership, $w['admin'], ['status' => InstructorAssignmentStatus::Active])->id;
    } elseif ($case === 'ended') {
        $w['assignment']->forceFill(['status' => InstructorAssignmentStatus::Ended, 'ended_at' => now()])->save();
    } elseif ($case === 'planned') {
        $w['assignment']->forceFill(['status' => InstructorAssignmentStatus::Planned, 'activated_at' => null])->save();
    } else {
        $w['session']->forceFill(['status' => AcademicSessionStatus::Closed, 'closed_at' => now()])->save();
    }

    $before = ($this->counts)();
    p5mCheck($this, $w, $w['instructor'], p5mExpect(['TI' => [404], 'TR' => [404], 'TW' => [404]]), $case, $ids);
    expect(($this->counts)())->toBe($before);
})->with(['another instructor\'s', 'ended', 'planned', 'in a closed session']);

it('answers 404 for an assessment of another section or class subject, and for an enrolment not on the roster', function () {
    $w = $this->w;
    $other = sectionFor($w['class'], $w['admin'], 'খ');
    $assignment = assignmentFor($other, $w['classSubject'], $w['instructorMembership'], $w['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $elsewhere = p5AssessmentFor($w, ['class_section_id' => $other->id, 'instructor_assignment_id' => $assignment->id, 'status' => 'published', 'item_count' => 3,
        'opens_on' => '2026-10-20', 'closes_on' => '2026-10-22', 'published_at' => now(), 'published_by_user_id' => $w['instructor']->id]);
    $before = ($this->counts)();

    p5mCheck($this, $w, $w['instructor'], p5mExpect([
        'T7' => [404], 'T8' => [404], 'T9' => [404], 'T10' => [404], 'T11' => [404], 'T12' => [404], 'T13' => [404], 'T14' => [404], 'T15' => [404], 'T16' => [404],
    ]), 'another section', ['inApp' => $elsewhere->id, 'paper' => $elsewhere->id, 'draft' => $elsewhere->id, 'draft2' => $elsewhere->id]);

    // The path child: another section's, moved away, ended, unknown.
    $outsider = studentMemberOf($w['institute'], 'sp5m_outsider');
    $outside = enrollmentFor($other, membershipOf($outsider, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    $w['enrollments'][2]->forceFill(['status' => EnrollmentStatus::Withdrawn, 'ended_at' => now()])->save();
    $moved = $w['enrollments'][1];
    p5aMove($moved, $other, $w['admin']);

    foreach ([$outside->id, $moved->id, $w['enrollments'][2]->id, newUlid()] as $enrollment) {
        p5mCheck($this, $w, $w['instructor'], p5mExpect(['T2' => [404], 'T14' => [404], 'T15' => [404]]), 'child '.$enrollment, ['enrollment' => $enrollment]);
    }

    expect(($this->counts)())->toBe($before);
});

it('answers 404 on the paper routes of an in-app check, and 409 on reads of draft and cancelled checks', function () {
    $w = $this->w;
    p5mCheck($this, $w, $w['instructor'], p5mExpect(['T13' => [404], 'T14' => [404], 'T15' => [404]]), 'in-app check', ['paper' => $w['inApp']->id]);

    $draftPaper = p5AssessmentFor($w, ['delivery' => 'paper']);
    $cancelledPaper = p5AssessmentFor($w, ['delivery' => 'paper', 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $w['instructor']->id]);
    $conflict = fn (string $status): array => [409, 'assessment.invalid_transition'];

    foreach (['draft' => $draftPaper, 'cancelled' => $cancelledPaper] as $status => $check) {
        $expected = p5mExpect(['T12' => $conflict($status), 'T13' => $conflict($status), 'T14' => $conflict($status), 'T15' => $conflict($status)]);
        p5mCheck($this, $w, $w['instructor'], $expected, $status, ['inApp' => $check->id, 'paper' => $check->id]);
        p5mSend($this, $w['instructor'], p5mRoutes($w, ['paper' => $check->id])['T13'])->assertJsonPath('status', $status);
    }

    p5mCheck($this, $w, $w['instructor'], p5mExpect(['T16' => [200]]), 'draft print', ['inApp' => $draftPaper->id]);
    p5mCheck($this, $w, $w['instructor'], p5mExpect(['T16' => [409, 'assessment.invalid_transition']]), 'cancelled print', ['inApp' => $cancelledPaper->id]);
    expect(DB::table('assessment_paper_sheets')->count())->toBe(0);
});

it('pauses the teacher and admin columns with their own feature, and academics pauses them all', function () {
    $w = $this->w;
    $feature = fn (string $key): array => [403, 'institute.feature_disabled', $key];

    p5FeatureAt($w['institute'], FeatureKey::ClassInsights, false, now());
    p5mCheck($this, $w, $w['instructor'], p5mExpect(['TI' => $feature('class_insights'), 'T4' => [200], 'T5' => [200], 'T7' => [200]]), 'class_insights off');
    p5mCheck($this, $w, $w['admin'], p5mExpect(['O1' => $feature('class_insights'), 'O2' => [200], 'TI' => [403, 'auth.forbidden']]), 'admin, class_insights off');
    p5FeatureAt($w['institute'], FeatureKey::ClassInsights, true, now());

    p5FeatureAt($w['institute'], FeatureKey::Assessments, false, now());
    p5mCheck($this, $w, $w['instructor'], p5mExpect(['TR' => $feature('assessments'), 'TW' => $feature('assessments'), 'T1' => [200]]), 'assessments off');
    p5mCheck($this, $w, $w['admin'], p5mExpect(['O2' => $feature('assessments'), 'O1' => [200]]), 'admin, assessments off');
    p5mCheck($this, $w, $w['student'], p5mExpect(['SR' => $feature('assessments'), 'SW' => $feature('assessments')]), 'student, assessments off');
    p5FeatureAt($w['institute'], FeatureKey::Assessments, true, now());

    p5FeatureAt($w['institute'], FeatureKey::Academics, false, now());
    p5mCheck($this, $w, $w['instructor'], p5mExpect(['TI' => $feature('academics'), 'TR' => $feature('academics'), 'TW' => $feature('academics')]), 'academics off');
    p5mCheck($this, $w, $w['admin'], p5mExpect(['AO' => $feature('academics')]), 'admin, academics off');
    p5FeatureAt($w['institute'], FeatureKey::Academics, true, now());

    p5FeatureAt($w['institute'], FeatureKey::Learning, false, now());
    p5mCheck($this, $w, $w['student'], p5mExpect(['SP' => $feature('learning'), 'S1' => [200], 'S2' => [200]]), 'student, learning off');
    expect(DB::table('assessments')->count())->toBe(4);
});

it('refuses an instructor whose role lost institute.assigned_classes.view while the assignment is active', function () {
    $w = $this->w;
    revokeRolePermission(RoleKey::Instructor, 'institute.assigned_classes.view');

    p5mCheck($this, $w, $w['instructor'], p5mExpect(['TI' => [403, 'auth.forbidden'], 'TR' => [403, 'auth.forbidden'], 'TW' => [403, 'auth.forbidden']]), 'without assigned_classes.view');
});

it('gives an Institute Admin who teaches access only through an assignment another admin made (D-234)', function () {
    $w = $this->w;
    $membership = membershipOf($w['admin'], $w['institute']);
    app(AssignInstituteRole::class)->handle($membership, RoleKey::Instructor, $w['admin']);
    $otherSection = sectionFor($w['class'], $w['admin'], 'খ');
    $secondAdmin = applicantUser('01811111177');
    memberOf($secondAdmin, $w['institute'], RoleKey::InstituteAdmin);

    // Made by another Institute Admin: the teacher columns answer, the learner ones do not.
    $assignment = assignmentFor($otherSection, $w['classSubject'], $membership, $secondAdmin, ['status' => InstructorAssignmentStatus::Active]);
    foreach (range(1, 2) as $n) {
        $kid = studentMemberOf($w['institute'], 'sp5m_b'.$n);
        enrollmentFor($otherSection, membershipOf($kid, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active, 'roll_number' => (string) $n]);
    }
    $child = DB::table('student_enrollments')->where('class_section_id', $otherSection->id)->orderBy('roll_number')->value('id');
    $ids = ['assignment' => $assignment->id, 'enrollment' => $child];
    $forbidden = [403, 'auth.forbidden'];

    p5mCheck($this, $w, $w['admin'], p5mExpect([
        'T1' => [200], 'T2' => [200], 'T3' => [200], 'T4' => [200], 'T5' => [200], 'AO' => [200],
        'SP' => $forbidden, 'SR' => $forbidden, 'SW' => $forbidden, 'GW' => [404], 'SC' => $forbidden,
    ]), 'admin teaching', $ids);
    p5mSend($this, $w['admin'], p5mRoutes($w, $ids)['T6'])->assertCreated();
    // The world's own assignment is another instructor's.
    p5mCheck($this, $w, $w['admin'], p5mExpect(['T1' => [404], 'T5' => [404]]), 'admin, another assignment');

    // Self-made: 404 on every teacher route, the admin columns unchanged.
    $assignment->forceFill(['assigned_by_user_id' => $w['admin']->id])->save();
    $before = ($this->counts)();
    p5mCheck($this, $w, $w['admin'], p5mExpect(['TI' => [404], 'T4' => [404], 'T5' => [404], 'T6' => [404], 'AO' => [200]]), 'admin self-assigned', $ids);
    expect(($this->counts)())->toBe($before);
});

it('lets the student use their own checks and practice, and nothing of another section, delivery or status', function () {
    $w = $this->w;
    $forbidden = [403, 'auth.forbidden'];
    p5aRecurring($w, 0, $w['catalogue']['m1'], '2026-10-17', '2026-10-18');
    $practiceQuestion = checkQuestionFor($w['practice'], 'choice', 1, $w['outline']['concepts']['first']);
    checkOptionFor($practiceQuestion, 1, true);
    checkOptionFor($practiceQuestion, 2);
    $routes = p5mRoutes($w);

    p5mSend($this, $w['student'], $routes['P1'])->assertCreated();
    p5mSend($this, $w['student'], $routes['S1'])->assertOk()->assertJsonPath('data.assessments.0.id', $w['inApp']->id);
    p5mSend($this, $w['student'], $routes['S3'])->assertCreated();
    p5mSend($this, $w['student'], $routes['S2'])->assertOk();
    $item = p5aItems($w['inApp'])[0];
    p5mSend($this, $w['student'], [...$routes['S4'], 2 => ['request_key' => learningKey(), 'item_id' => $item->id, 'option_key' => 1]])->assertOk();
    p5mSend($this, $w['student'], $routes['S5'])->assertOk();
    p5mCheck($this, $w, $w['student'], p5mExpect(['TI' => $forbidden, 'TR' => $forbidden, 'TW' => $forbidden, 'AO' => $forbidden, 'GW' => [404], 'SC' => $forbidden]), 'student');

    // A student token with the needed abilities answers as the browser session.
    $token = p5mToken($this, 'sp5kid2', 'username', ['institute:read', 'institute:write']);
    p5mSend($this, $token, $routes['S1'])->assertOk();
    p5mSend($this, $token, $routes['S3'])->assertCreated();

    // Draft, cancelled, paper and another section's checks: 404.
    $other = sectionFor($w['class'], $w['admin'], 'খ');
    $assignment = assignmentFor($other, $w['classSubject'], $w['instructorMembership'], $w['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $elsewhere = p5aPublished([...$w, 'section' => $other, 'assignment' => $assignment]);
    $cancelled = p5AssessmentFor($w, ['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $w['instructor']->id]);
    $before = ($this->counts)();

    foreach ([$w['draft']->id, $cancelled->id, $w['paper']->id, $elsewhere->id] as $id) {
        p5mCheck($this, $w, $w['students'][2], p5mExpect(['S2' => [404], 'SW' => [404]]), 'student, check '.$id, ['inApp' => $id]);
    }
    expect(($this->counts)())->toBe($before);

    // A child who moved to another section: the old section's check is 404, nothing written.
    p5aMove($w['enrollments'][2], $other, $w['admin']);
    p5mCheck($this, $w, $w['students'][2], p5mExpect(['S2' => [404], 'SW' => [404]]), 'moved student');
    expect(($this->counts)())->toBe($before);
});

it('answers a student without a current enrolment here with an empty list and 404 elsewhere', function () {
    $w = $this->w;
    $loner = studentMemberOf($w['institute'], 'sp5m_loner');
    learnerFor($loner);

    p5mSend($this, $loner, p5mRoutes($w)['S1'])->assertOk()->assertJsonPath('data.current_class', null)->assertJsonPath('data.assessments', []);
    p5mCheck($this, $w, $loner, p5mExpect(['SP' => [404], 'S2' => [404], 'SW' => [404]]), 'student without enrolment');
    expect(DB::table('assessment_attempts')->count())->toBe(0);
});

it('answers the guardian\'s weekly summary for every link state', function () {
    $w = $this->w;
    $weekly = fn (User $guardian, ?User $child = null): TestResponse => p5mSend($this, $guardian, p5mRoutes($w, ['student' => ($child ?? $w['student'])->id])['G1']);

    $weekly($w['guardian'])->assertOk()->assertJsonPath('data.available', true);
    p5mSend($this, p5mToken($this, '01955555557', 'phone', ['guardian:read']), p5mRoutes($w)['G1'])->assertOk();

    foreach ([
        ['01922222255', GuardianLinkStatus::PendingGuardianAcceptance, ['verified_at' => null]],
        ['01933333355', GuardianLinkStatus::Rejected, ['verified_at' => null, 'decided_at' => now()]],
        ['01944444455', GuardianLinkStatus::Revoked, ['revoked_at' => now()]],
    ] as [$phone, $status, $state]) {
        $guardian = guardianUser($phone);
        guardianLinkFor($guardian, $w['student'], $w['institute'], ['status' => $status, ...$state]);
        $weekly($guardian)->assertNotFound();
    }

    // A link to child A, the path naming child B.
    $weekly($w['guardian'], $w['students'][1])->assertNotFound();

    membershipOf($w['student'], $w['institute'])->forceFill(['status' => MembershipStatus::Suspended])->save();
    $weekly($w['guardian'])->assertForbidden()->assertJsonPath('code', 'guardian_link.inactive');
    membershipOf($w['student'], $w['institute'])->forceFill(['status' => MembershipStatus::Active])->save();

    $w['enrollment']->forceFill(['status' => EnrollmentStatus::Completed, 'ended_at' => now()])->save();
    $weekly($w['guardian'])->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.subjects', []);
});

it('serves the Studio catalogue to content staff and Global Admins only', function () {
    $w = $this->w;

    foreach ([$w['author'], $w['reviewer'], $w['globalAdmin']] as $staff) {
        p5mSend($this, $staff, p5mRoutes($w)['C1'])->assertOk();
    }
});
