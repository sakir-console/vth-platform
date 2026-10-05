<?php

/*
| Privacy and minimisation of the Phase 5 responses and requests (spec
| §4.6, §7.1, §7.4; D-213, D-215, D-224, D-227, D-228, D-233): no reward,
| ranking or score key and no instant or request trace in a staff or
| guardian response; child-derived dates without a time of day; roll order
| under shuffled insertion and results in reverse roll order, equal to the
| Phase 2 roster query; every GET's own query allow-list and every write's
| prohibited keys; API tokens refused on child-level staff data; no child
| id or name for the Institute Admin; no staff text for the guardian; no
| other child for the child; no `student_user_id` key or child user id in a
| staff response; no free text in the Phase 5 learner tables; the D-224
| source scan; no read of the global mastery projection; no-store headers;
| an assignment ended between two requests answers 404.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Assessment\Http\Requests\CreateAssessmentRequest;
use App\Modules\Assessment\Support\RosterOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(RefreshDatabase::class);

const P5PV_REWARD_KEYS = '/^(stars?|star_.*|badges?|streak.*|rank|position_in_class|percentile|average|score)$/';

const P5PV_TRACE_KEYS = '/^(started_at|submitted_at|last_activity_at|occurred_at|answered_at|ip_address|user_agent)$/';

const P5PV_STAFF_INSTANTS = ['updated_at', 'published_at', 'closed_at', 'cancelled_at'];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    // Many requests per test: the per-minute read limits are not under test here.
    config([
        'vth.analytics.reads_per_minute' => 100000, 'vth.learning.reads_per_minute' => 100000, 'vth.assessment.writes_per_minute' => 100000,
        'vth.learning.writes_per_minute' => 100000, 'vth.learning.writes_per_day' => 100000,
    ]);
    $w = p5aWorld(5);
    // Shuffled insertion: roll numbers '10', '2', none, '1A', '9' → roll order 2, 9, 10, 1A, none.
    foreach (['10', '2', null, '1A', '9'] as $index => $roll) {
        DB::table('student_enrollments')->where('id', $w['enrollments'][$index]->id)->update(['roll_number' => $roll]);
    }
    $w['rollOrder'] = array_map(fn (int $index): string => $w['enrollments'][$index]->id, [1, 4, 0, 3, 2]);

    // Learning: struggling, recurring and seen mistakes, a practice set, activity.
    $first = $w['outline']['concepts']['first']->id;
    p5PracticeVersionFor($w, $w['catalogue']['m1']);
    p5aStruggling($w, 0, $first, '2026-10-18');
    p5aRecurring($w, 0, $w['catalogue']['m1'], '2026-10-18', '2026-10-19');
    p5aObserve($w, 1, $w['catalogue']['m2'], '2026-10-19');
    p5aEvidence($w, 2, $first, '2026-10-19', true);

    // An in-app check: correct answers in reverse roll order (the last in roll order has the most).
    $w['inApp'] = p5aPublished($w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-21']);
    $items = p5aItems($w['inApp']);
    foreach ([1 => 0, 4 => 1, 0 => 2, 3 => 3, 2 => 3] as $index => $correct) {
        $attempt = p5AttemptFor($w['inApp'], $w['enrollments'][$index], ['status' => 'submitted', 'submitted_at' => p5aNoon('2026-10-19')]);
        foreach ($items as $position => $item) {
            $right = $position < $correct;
            p5AnswerFor($attempt, $item, $item->question_type->value === 'number'
                ? ['number_value' => $right ? 12 : 7, 'is_correct' => $right]
                : ['option_id' => p5aOption($w['q'][$position], $right ? 1 : 2)->id, 'is_correct' => $right]);
        }
    }

    // A paper check with one entered sheet.
    $w['paper'] = p5aPublished($w, ['delivery' => 'paper'], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    $sheet = p5SheetFor($w, $w['paper'], $w['enrollments'][0]);
    foreach (p5aItems($w['paper']) as $item) {
        p5MarkFor($sheet, $item);
    }

    $w['guardian'] = guardianUser('01955555558');
    guardianLinkFor($w['guardian'], $w['student'], $w['institute']);
    $this->w = $w;
});

if (! function_exists('p5pvGet')) {
    /**
     * @param  array<string, mixed>  $w
     */
    function p5pvGet(TestCase $test, array $w, string $actor, string $uri): TestResponse
    {
        app('auth')->forgetGuards();
        $test->withoutToken();

        return actAs($test, $w[$actor]->refresh())->getJson($uri);
    }

    /**
     * The staff and guardian reads of the world: name => [actor, uri].
     *
     * @param  array<string, mixed>  $w
     * @return array<string, array{0: string, 1: string}>
     */
    function p5pvStaffReads(array $w): array
    {
        $a = fn (string $suffix): string => p5aPath($w, $suffix);

        return [
            'T1' => ['instructor', $a('/insights')],
            'T2' => ['instructor', $a('/insights/students/'.$w['enrollments'][0]->id)],
            'T3' => ['instructor', $a('/misconceptions/'.$w['catalogue']['m1']->learning_misconception_id.'/practice-sheet')],
            'T4' => ['instructor', $a('/question-bank')],
            'T5' => ['instructor', $a('/assessments')],
            'T7' => ['instructor', $a('/assessments/'.$w['inApp']->id)],
            'T12' => ['instructor', $a('/assessments/'.$w['inApp']->id.'/results')],
            'T12p' => ['instructor', $a('/assessments/'.$w['paper']->id.'/results')],
            'T13' => ['instructor', $a('/assessments/'.$w['paper']->id.'/paper-sheets')],
            'T14' => ['instructor', $a('/assessments/'.$w['paper']->id.'/paper-sheets/'.$w['enrollments'][0]->id)],
            'T16' => ['instructor', $a('/assessments/'.$w['inApp']->id.'/print?copy=key')],
            'O1' => ['admin', institutePath($w['institute'], '/oversight/learning')],
            'O2' => ['admin', institutePath($w['institute'], '/oversight/assessments')],
            'G1' => ['guardian', '/api/v1/guardian/children/'.$w['student']->id.'/weekly-summary'],
        ];
    }

    /**
     * Every string value at a path that looks like a date or an instant.
     *
     * @param  array<mixed>  $data
     * @return list<array{path: string, key: string, value: string}>
     */
    function p5pvDates(array $data, string $path = ''): array
    {
        $found = [];

        foreach ($data as $key => $value) {
            $here = $path === '' ? (string) $key : $path.'.'.$key;

            if (is_array($value)) {
                array_push($found, ...p5pvDates($value, $here));
            } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
                $found[] = ['path' => $here, 'key' => (string) $key, 'value' => $value];
            }
        }

        return $found;
    }
}

it('sends no reward, ranking, score, instant or request-trace key to staff or guardians', function () {
    $w = $this->w;

    foreach (p5pvStaffReads($w) as $route => [$actor, $uri]) {
        $data = p5pvGet($this, $w, $actor, $uri)->assertOk()->json();

        foreach (p5aKeys($data) as $key) {
            expect($key)->not->toMatch(P5PV_REWARD_KEYS, "{$route}: {$key}")
                ->and($key)->not->toMatch(P5PV_TRACE_KEYS, "{$route}: {$key}")
                ->and($key)->not->toBe('student_user_id', "{$route}: {$key}");
        }
    }
});

it('sends child-derived dates without a time of day; the only instants are the staff ones', function () {
    $w = $this->w;

    foreach (['T1', 'T2', 'T12', 'T12p', 'T14', 'G1'] as $route) {
        [$actor, $uri] = p5pvStaffReads($w)[$route];
        $dates = p5pvDates(p5pvGet($this, $w, $actor, $uri)->assertOk()->json('data'));
        expect($dates)->not->toBeEmpty();

        foreach ($dates as ['path' => $path, 'key' => $key, 'value' => $value]) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                continue;
            }

            // A TeacherAssessmentRow's or the PaperSheet's own staff instants.
            $staff = in_array($key, P5PV_STAFF_INSTANTS, true) && (str_starts_with($path, 'assessment.') || ($route === 'T14' && $path === 'updated_at'));
            expect($staff)->toBeTrue("{$route}: {$path} = {$value} is an instant");
        }
    }
});

it('lists children in roll order whatever their results, as the Phase 2 roster query does', function () {
    $w = $this->w;
    $roster = p5pvGet($this, $w, 'instructor', p5aPath($w, '/students'))->assertOk()->json('data');
    $phase2 = array_column($roster, 'enrollment_id');
    $sorted = array_column(RosterOrder::sort(array_map(fn (array $row): array => ['roll_number' => $row['roll_number'], 'enrollment_id' => $row['enrollment_id']], array_reverse($roster))), 'enrollment_id');

    expect($phase2)->toBe($w['rollOrder'])->and($sorted)->toBe($w['rollOrder']);

    $ids = fn (array $rows): array => array_column(array_column($rows, 'student'), 'enrollment_id');
    $results = p5pvGet($this, $w, 'instructor', p5pvStaffReads($w)['T12'][1])->assertOk()->json('data.children');

    expect($ids($results))->toBe($w['rollOrder'])
        ->and(array_column(array_column($results, 'result'), 'correct'))->toBe([0, 1, 2, 3, 3])
        ->and($ids(p5pvGet($this, $w, 'instructor', p5pvStaffReads($w)['T1'][1])->json('data.students')))->toBe($w['rollOrder'])
        ->and($ids(p5pvGet($this, $w, 'instructor', p5pvStaffReads($w)['T13'][1])->json('data.children')))->toBe($w['rollOrder']);
});

it('accepts exactly each GET\'s own query keys', function () {
    $w = $this->w;
    $reads = p5pvStaffReads($w);
    $topic = $w['outline']['topics'][0]->lineage_id;
    $student = p5aStudentPath($w);
    $routes = [
        'T1' => ['instructor', $reads['T1'][1], []],
        'T2' => ['instructor', $reads['T2'][1], []],
        'T3' => ['instructor', $reads['T3'][1], []],
        'T4' => ['instructor', $reads['T4'][1], [
            'topic_lineage_id' => $topic, 'learning_concept_id' => $w['outline']['concepts']['first']->id,
            'learning_misconception_id' => $w['catalogue']['m1']->learning_misconception_id, 'type' => 'choice', 'paper_only' => '1', 'page' => '1', 'per_page' => '10',
        ]],
        'T5' => ['instructor', $reads['T5'][1], ['status' => 'published', 'page' => '1', 'per_page' => '10']],
        'T7' => ['instructor', $reads['T7'][1], []],
        'T12' => ['instructor', $reads['T12'][1], []],
        'T13' => ['instructor', $reads['T13'][1], []],
        'T14' => ['instructor', $reads['T14'][1], []],
        'T16' => ['instructor', p5aPath($w, '/assessments/'.$w['inApp']->id.'/print'), ['copy' => 'questions']],
        'O1' => ['admin', $reads['O1'][1], []],
        'O2' => ['admin', $reads['O2'][1], ['page' => '1', 'per_page' => '10']],
        'S1' => ['student', $student, []],
        'S2' => ['student', $student.'/'.$w['inApp']->id, []],
        'G1' => ['guardian', $reads['G1'][1], ['week' => '2026-10-17']],
        'C1' => ['author', '/api/v1/admin/misconceptions', ['curriculum_id' => $w['curriculum']->id, 'curriculum_version_id' => $w['curriculumVersion']->id]],
    ];
    $with = fn (string $uri, array $query): string => $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($query);

    foreach ($routes as $route => [$actor, $uri, $listed]) {
        p5pvGet($this, $w, $actor, $listed === [] ? $uri : $with($uri, $listed))->assertOk();

        foreach (['sort' => 'name', 'order' => 'desc', 'institute_id' => $w['institute']->id, 'student_user_id' => $w['student']->id, 'enrollment_id' => $w['enrollment']->id, 'p5_unknown' => '1'] as $key => $value) {
            $response = p5pvGet($this, $w, $actor, $with($uri, [...$listed, $key => $value]));
            expect($response->getStatusCode())->toBe(422, "{$route} ?{$key}")
                ->and($response->json('code'))->toBe('validation.failed', "{$route} ?{$key}")
                ->and(array_keys($response->json('errors') ?? []))->toContain($key);
        }
    }
});

it('refuses every prohibited key in every write body', function () {
    $w = $this->w;
    $draft = p5AssessmentFor($w);
    $writes = [
        'T6' => ['instructor', 'POST', p5aPath($w, '/assessments'), ['create_key' => learningKey(), 'title' => 'যাচাই', 'delivery' => 'in_app']],
        'T8' => ['instructor', 'PUT', p5aPath($w, '/assessments/'.$draft->id), ['version' => 1, 'title' => 'যাচাই', 'delivery' => 'in_app', 'opens_on' => null, 'closes_on' => null, 'question_ids' => []]],
        'T9' => ['instructor', 'POST', p5aPath($w, '/assessments/'.$draft->id.'/publish'), ['version' => 1]],
        'T15' => ['instructor', 'PUT', p5aPath($w, '/assessments/'.$w['paper']->id.'/paper-sheets/'.$w['enrollments'][1]->id), ['version' => null, 'absent' => true]],
        'P1' => ['student', 'POST', institutePath($w['institute'], '/learning/class-subjects/'.$w['classSubject']->id.'/practice-runs'), ['request_key' => learningKey(), 'learning_misconception_id' => $w['catalogue']['m1']->learning_misconception_id]],
        'S3' => ['student', 'POST', p5aStudentPath($w, '/'.$w['inApp']->id.'/attempt'), ['request_key' => learningKey()]],
        'S4' => ['student', 'POST', p5aStudentPath($w, '/'.$w['inApp']->id.'/attempt/answers'), ['request_key' => learningKey(), 'item_id' => p5aItems($w['inApp'])[0]->id, 'option_key' => 1]],
        'S5' => ['student', 'POST', p5aStudentPath($w, '/'.$w['inApp']->id.'/attempt/submit'), ['request_key' => learningKey()]],
    ];
    $before = DB::table('assessments')->count() + DB::table('assessment_paper_sheets')->count() + DB::table('learning_runs')->count();

    foreach ($writes as $route => [$actor, $method, $uri, $body]) {
        foreach ([...CreateAssessmentRequest::PHASE5_PROHIBITED, 'message', 'description'] as $key) {
            app('auth')->forgetGuards();
            $response = actAs($this, $w[$actor]->refresh())->json($method, $uri, [...$body, $key => 'x']);
            expect($response->getStatusCode())->toBe(422, "{$route} {$key}")
                ->and(array_keys($response->json('errors') ?? []))->toContain($key);
        }
    }

    expect(DB::table('assessments')->count() + DB::table('assessment_paper_sheets')->count() + DB::table('learning_runs')->count())->toBe($before);
});

it('serves child-level staff data to the browser session only, never to an API token (D-233)', function () {
    $w = $this->w;
    $token = issueTokenFor($this, '01977777755', ['institute:read', 'institute:write']);
    $reads = p5pvStaffReads($w);
    $send = function (string $method, string $uri, array $body = []) use ($token): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($token)->json($method, $uri, $body);
    };

    foreach (['T1', 'T2', 'T12', 'T13', 'T14'] as $route) {
        $send('GET', $reads[$route][1])->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    }
    $send('PUT', p5aPath($w, '/assessments/'.$w['paper']->id.'/paper-sheets/'.$w['enrollments'][1]->id), ['version' => null, 'absent' => true])
        ->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    foreach (['T3', 'T4', 'T5', 'T7', 'T16'] as $route) {
        $send('GET', $reads[$route][1])->assertOk();
    }
    expect(DB::table('assessment_paper_sheets')->count())->toBe(1);
});

it('never names or identifies a child to the Institute Admin, a staff text to the guardian, or another child to a child', function () {
    $w = $this->w;
    $childIds = [...array_map(fn ($e) => $e->id, $w['enrollments']), ...array_map(fn ($s) => $s->id, $w['students'])];
    $names = array_map(fn ($s) => $s->display_name, $w['students']);

    foreach (['O1', 'O2'] as $route) {
        $body = (string) p5pvGet($this, $w, 'admin', p5pvStaffReads($w)[$route][1])->assertOk()->getContent();
        $decoded = json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE);

        foreach ([...$childIds, ...$names] as $needle) {
            expect($decoded)->not->toContain($needle);
        }
    }

    $weekly = p5pvGet($this, $w, 'guardian', p5pvStaffReads($w)['G1'][1])->assertOk();
    $weeklyText = (string) json_encode($weekly->json(), JSON_UNESCAPED_UNICODE);
    expect($weekly->json('data.subjects.0.returning_mistakes.0'))->toBe(['learner_title' => 'পরীক্ষামূলক অনুশীলন ক', 'guardian_tip' => 'পরীক্ষামূলক বাড়ির কাজ', 'lang' => 'bn'])
        ->and($weeklyText)->not->toContain('পরীক্ষামূলক ভুল')
        ->and($weeklyText)->not->toContain('পরীক্ষামূলক শিক্ষক পরামর্শ');
    foreach (p5aKeys($weekly->json()) as $key) {
        expect($key)->not->toBeIn(['title', 'teacher_tip', 'learning_misconception_id']);
    }

    // The child (roster index 0) sees no other child, before or after the end.
    $student = p5aStudentPath($w);
    foreach (['2026-10-20 06:00:00', '2026-10-22 06:00:00'] as $instant) {
        $this->travelTo($instant);
        foreach ([$student, $student.'/'.$w['inApp']->id] as $uri) {
            $text = (string) p5pvGet($this, $w, 'student', $uri)->assertOk()->getContent();

            foreach (array_slice($childIds, 1, 4) as $other) {
                expect($text)->not->toContain($other);
            }
            foreach (array_slice($childIds, 6) as $other) {
                expect($text)->not->toContain($other);
            }
            expect($text)->not->toContain('student_user_id');
        }
    }
});

it('never sends a child\'s user id in a staff response', function () {
    $w = $this->w;

    foreach (p5pvStaffReads($w) as $route => [$actor, $uri]) {
        if ($actor === 'guardian') {
            continue;
        }

        $body = (string) p5pvGet($this, $w, $actor, $uri)->assertOk()->getContent();

        foreach ($w['students'] as $student) {
            expect($body)->not->toContain($student->id, $route);
        }
    }

    $saved = p5aSaveSheet($this, $w, $w['paper']->id, $w['enrollments'][1]->id, ['version' => null, 'absent' => true])->assertOk()->getContent();
    foreach ($w['students'] as $student) {
        expect((string) $saved)->not->toContain($student->id);
    }
});

it('keeps free text out of the Phase 5 learner tables', function () {
    $columns = DB::table('information_schema.columns')
        ->where('table_schema', DB::raw('database()'))
        ->whereIn('table_name', ['learning_misconception_observations', 'assessment_attempts', 'assessment_answers'])
        ->get(['table_name', 'column_name', 'data_type', 'character_maximum_length'])
        ->map(fn (object $row): array => array_change_key_case((array) $row, CASE_LOWER));

    expect($columns->pluck('table_name')->unique()->count())->toBe(3);

    foreach ($columns as $column) {
        $label = $column['table_name'].'.'.$column['column_name'];
        expect($column['data_type'])->not->toBeIn(['text', 'tinytext', 'mediumtext', 'longtext', 'json', 'blob'], $label);

        if ($column['data_type'] === 'varchar') {
            expect((int) $column['character_maximum_length'])->toBeLessThanOrEqual(40, $label);
        }
        if ($column['data_type'] === 'char') {
            expect((int) $column['character_maximum_length'])->toBeIn([26, 36], $label);
        }
    }
});

it('declares no staff free-text field in a Phase 5 Form Request (D-224)', function () {
    $root = dirname(__DIR__, 3).'/app/Modules';
    $files = [
        ...glob($root.'/Assessment/Http/Requests/*.php') ?: [],
        ...glob($root.'/Analytics/Http/Requests/*.php') ?: [],
        $root.'/Learning/Http/Requests/StartPracticeRunRequest.php',
        $root.'/Content/Http/Requests/MisconceptionCatalogueRequest.php',
    ];
    expect(count($files))->toBe(18);

    foreach ($files as $file) {
        // The prohibited lists name these keys to refuse them; everything else may not.
        $source = (string) preg_replace('/const\s+\w*PROHIBITED\w*\s*=\s*\[[^\]]*\];/s', '', (string) file_get_contents($file));

        expect(preg_match('/[\'"](\w+\.)*(\*\.)?(note|notes|comment|comments|remark|remarks|reason|reasons|message|description|feedback|score|rank|sort|order)[\'"]/', $source, $match))
            ->toBe(0, basename($file).' names '.($match[0] ?? ''));
    }
});

it('never reads the global mastery projection for a teacher, admin or guardian', function () {
    $w = $this->w;
    DB::enableQueryLog();

    foreach (p5pvStaffReads($w) as $route => [$actor, $uri]) {
        DB::flushQueryLog();
        p5pvGet($this, $w, $actor, $uri)->assertOk();

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'learning_concept_mastery'))->all())->toBe([], $route);
    }
});

it('sends every Phase 5 JSON response uncached, except the Studio catalogue', function () {
    $w = $this->w;

    foreach (p5pvStaffReads($w) as $route => [$actor, $uri]) {
        p5pvGet($this, $w, $actor, $uri)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Pragma', 'no-cache');
    }

    foreach ([p5aStudentPath($w), p5aStudentPath($w, '/'.$w['inApp']->id)] as $uri) {
        p5pvGet($this, $w, 'student', $uri)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Pragma', 'no-cache');
    }

    p5aCreate($this, $w)->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    p5aSaveSheet($this, $w, $w['paper']->id, $w['enrollments'][1]->id, ['version' => null, 'absent' => true])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    p5aStart($this, $w, $w['inApp']->id, 0)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $catalogue = p5pvGet($this, $w, 'author', '/api/v1/admin/misconceptions?curriculum_id='.$w['curriculum']->id)->assertOk();
    expect((string) $catalogue->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('answers 404 on the next request once the assignment ended', function () {
    $w = $this->w;
    $insights = p5pvStaffReads($w)['T1'][1];
    p5pvGet($this, $w, 'instructor', $insights)->assertOk();

    $w['assignment']->forceFill(['status' => InstructorAssignmentStatus::Ended, 'ended_at' => now()])->save();

    p5pvGet($this, $w, 'instructor', $insights)->assertNotFound();
    p5pvGet($this, $w, 'instructor', p5pvStaffReads($w)['T5'][1])->assertNotFound();
    p5aCreate($this, $w)->assertNotFound();
});
