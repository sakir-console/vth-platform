<?php

/*
| The Phase 3 authorization matrix (spec §4.2, §4.6, §5.1 "Discard", §5.3,
| §10.1 B7): every endpoint 1–38 answered for every actor with the expected
| status and code. Actors that are refused before any record is read (guest,
| institute accounts, Global Admin, tokens, revoked, suspended and
| must-change-password staff) are checked on all 38 routes against one
| world; the content roles (author, reviewer, author + reviewer) are checked
| cell by cell on their own and other staff's versions, including the
| Discard and Media upload columns. Paused features change exactly the two
| library cells.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use App\Modules\Institute\Access\FeatureKey;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    Storage::fake('content_media');
});

const MATRIX_STUDIO_GET = [4, 6, 8, 14, 15, 16, 17, 20, 27, 28, 29, 31];
const MATRIX_AUTHOR_WRITES = [5, 7, 9, 10, 18, 19, 21, 22];
const MATRIX_REVIEW = [11, 12, 23, 24, 25];
const MATRIX_DISCARD = [13, 26];
const MATRIX_UPLOAD = [30];
const MATRIX_STAFF = [1, 2, 3];
const MATRIX_LIBRARY = [32, 33, 34, 35];
const MATRIX_ASSIGNED = [36, 37, 38];
const MATRIX_MESSAGE = 'অনুগ্রহ করে আবার দেখুন।';

if (! function_exists('matrixWorld')) {
    /**
     * One world for the actors refused before any record is read: a
     * published Mathematics lesson with an image and an audio block, a
     * lesson draft, a Bangla curriculum draft, an institute whose
     * Mathematics class subject is taught by an instructor, and a content
     * staff account to change roles on.
     *
     * @return array<string, mixed>
     */
    function matrixWorld(mixed $test): array
    {
        $author = curriculumAuthor();
        $reviewer = curriculumReviewer();
        $outline = lessonOutline($author, $reviewer);
        $media = matrixMedia($author);
        $published = matrixPublished($test, $author, $reviewer, $outline, $media);
        $draft = lessonDraftVia($test, $author, $outline, ['curriculum_topic_id' => $outline['topics'][1]->id]);
        $bangla = curriculumFor($author, 'bangla');
        $curriculumDraft = curriculumVersionFor($bangla, $author);

        [$institute, $instituteAdmin] = readyInstitute();
        $session = academicSessionFor($institute, $instituteAdmin, ['status' => AcademicSessionStatus::Active]);
        $class = sessionClassFor($session, $instituteAdmin);
        $section = sectionFor($class, $instituteAdmin);
        $maths = classSubjectFor($class, $instituteAdmin, 'mathematics');
        [$teacher, $membership] = instructorMember($institute);
        $assignment = assignmentFor($section, $maths, $membership, $instituteAdmin, ['status' => InstructorAssignmentStatus::Active]);

        return [
            'author' => $author,
            'reviewer' => $reviewer,
            'outline' => $outline,
            'image' => $media['image'],
            'audio' => $media['audio'],
            'published' => $published,
            'draft' => $draft,
            'curriculum_draft' => $curriculumDraft,
            'institute' => $institute,
            'institute_admin' => $instituteAdmin,
            'maths' => $maths,
            'teacher' => $teacher,
            'assignment' => $assignment,
            'staff_target' => curriculumAuthor('target@example.com'),
        ];
    }

    /**
     * @return array{image: mixed, audio: mixed}
     */
    function matrixMedia(User $by): array
    {
        $image = mediaAssetFor($by, MediaKind::Image);
        $audio = mediaAssetFor($by, MediaKind::Audio);
        Storage::disk('content_media')->put($image->storage_path, 'webp-bytes');
        Storage::disk('content_media')->put($audio->storage_path, 'mp3-bytes');

        return ['image' => $image, 'audio' => $audio];
    }

    /**
     * A lesson published with the given media in its primary variant.
     *
     * @param  array{image: mixed, audio: mixed}  $media
     * @return array<string, mixed>
     */
    function matrixPublished(mixed $test, User $author, User $reviewer, array $outline, array $media): array
    {
        $detail = ['version' => 1, 'topic' => ['id' => $outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $outline['concepts']['first']->id]]];

        return publishedLessonVia($test, $author, $reviewer, $outline, lessonDocument($detail, ['variants' => [
            'primary' => [
                blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে বারবার যোগ', 'strong' => false]]]),
                blockInput('image', ['alt' => 'চারটি আপেল', 'caption' => null], null, ['decorative' => false], $media['image']->id),
                blockInput('audio', ['transcript' => 'গুণের গল্প', 'audio_media_id' => $media['audio']->id]),
            ],
            'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => [],
        ]]));
    }

    /**
     * The request of each endpoint 1–38 against the world, with a body that
     * the allowed actor would have accepted.
     *
     * @param  array<string, mixed>  $w
     * @return array<int, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    function matrixRoutes(array $w): array
    {
        $maths = $w['outline']['curriculum']->id;
        $current = $w['outline']['version']->id;
        $draft = $w['curriculum_draft'];
        $published = $w['published'];
        $lesson = $w['draft'];
        $library = "/api/v1/institutes/{$w['institute']->id}/content-library";
        $mine = "/api/v1/institutes/{$w['institute']->id}/my-classes/{$w['assignment']->id}";
        $content = $published['content_id'];

        return [
            1 => ['GET', '/api/v1/admin/content-staff', []],
            2 => ['POST', '/api/v1/admin/content-staff', ['current_password' => UserFactory::PASSWORD, 'display_name' => 'পরীক্ষামূলক লেখক', 'email' => 'matrix.writer@example.com', 'roles' => ['content_author'], 'locale' => 'bn']],
            3 => ['PATCH', "/api/v1/admin/content-staff/{$w['staff_target']->id}", [
                'current_password' => UserFactory::PASSWORD,
                'revision' => ContentStaffRevision::of(ContentStaffRevision::assignments([$w['staff_target']->id])->get()),
                'changes' => ['content_reviewer' => true],
            ]],
            4 => ['GET', '/api/v1/admin/curricula', []],
            5 => ['POST', '/api/v1/admin/curricula', ['academic_level_id' => academicLevelId(), 'subject_id' => subjectId('english')]],
            6 => ['GET', "/api/v1/admin/curricula/{$maths}", []],
            7 => ['POST', "/api/v1/admin/curricula/{$maths}/versions", ['textbook_edition' => '২০২৮', 'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত']]],
            8 => ['GET', "/api/v1/admin/curriculum-versions/{$current}", []],
            9 => ['PUT', "/api/v1/admin/curriculum-versions/{$draft->id}/document", sampleDocument($draft->version)],
            10 => ['POST', "/api/v1/admin/curriculum-versions/{$draft->id}/submit", ['version' => $draft->version]],
            11 => ['POST', "/api/v1/admin/curriculum-versions/{$draft->id}/request-changes", ['version' => $draft->version, 'message' => MATRIX_MESSAGE]],
            12 => ['POST', "/api/v1/admin/curriculum-versions/{$draft->id}/publish", ['version' => $draft->version]],
            13 => ['POST', "/api/v1/admin/curriculum-versions/{$draft->id}/discard", ['version' => $draft->version, 'reason' => MATRIX_MESSAGE]],
            14 => ['GET', "/api/v1/admin/curriculum-versions/{$current}/events", []],
            15 => ['GET', '/api/v1/admin/learning-concepts?subject_id='.subjectId('mathematics'), []],
            16 => ['GET', "/api/v1/admin/curricula/{$maths}/coverage", []],
            17 => ['GET', '/api/v1/admin/contents', []],
            18 => ['POST', '/api/v1/admin/contents', [
                'curriculum_id' => $maths, 'kind' => 'lesson', 'anchor' => 'topic', 'curriculum_topic_id' => $w['outline']['topics'][0]->id,
                'learning_concept_ids' => [], 'title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null],
            ]],
            19 => ['POST', "/api/v1/admin/contents/{$content}/versions", []],
            20 => ['GET', lessonPath($published['id']), []],
            21 => ['PUT', lessonPath($lesson['id'], 'document'), lessonDocument($lesson)],
            22 => ['POST', lessonPath($lesson['id'], 'submit'), ['version' => $lesson['version']]],
            23 => ['POST', lessonPath($lesson['id'], 'request-changes'), ['version' => $lesson['version'], 'message' => MATRIX_MESSAGE]],
            24 => ['POST', lessonPath($lesson['id'], 'publish'), ['version' => $lesson['version']]],
            25 => ['POST', lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => MATRIX_MESSAGE]],
            26 => ['POST', lessonPath($lesson['id'], 'discard'), ['version' => $lesson['version'], 'reason' => MATRIX_MESSAGE]],
            27 => ['GET', lessonPath($published['id'], 'events'), []],
            28 => ['GET', lessonPath($published['id'], 'preview'), []],
            29 => ['GET', '/api/v1/admin/media', []],
            30 => ['UPLOAD', '/api/v1/admin/media', []],
            31 => ['GET', "/api/v1/admin/media/{$w['image']->id}/file", []],
            32 => ['GET', $library, []],
            33 => ['GET', "{$library}/class-subjects/{$w['maths']->id}", []],
            34 => ['GET', "{$library}/class-subjects/{$w['maths']->id}/lessons/{$content}", []],
            35 => ['GET', "{$library}/class-subjects/{$w['maths']->id}/lessons/{$content}/media/{$w['image']->id}", []],
            36 => ['GET', "{$mine}/curriculum", []],
            37 => ['GET', "{$mine}/lessons/{$content}", []],
            38 => ['GET', "{$mine}/lessons/{$content}/media/{$w['image']->id}", []],
        ];
    }

    /**
     * Sends one matrix request as the given actor: a user signed in with a
     * session, an API token, or nobody.
     *
     * @param  array{0: string, 1: string, 2: array<string, mixed>}  $route
     */
    function matrixSend(mixed $test, User|string|null $actor, array $route): TestResponse
    {
        [$method, $uri, $body] = $route;
        app('auth')->forgetGuards();

        if ($actor instanceof User) {
            $test->withoutToken();
            actAs($test, $actor);
        } elseif (is_string($actor)) {
            $test->withToken($actor);
        } else {
            $test->withoutToken();
        }

        if ($method === 'UPLOAD') {
            return $test->post($uri, ['file' => UploadedFile::fake()->createWithContent('lesson.png', pngBytes()), 'label' => 'পরীক্ষার ছবি'], ['Accept' => 'application/json']);
        }

        return $test->json($method, $uri, $body);
    }

    /**
     * @param  array{0: int, 1: string|null}  $expected
     */
    function matrixAssert(TestResponse $response, int $number, array $expected, string $actor): void
    {
        [$status, $code] = $expected;

        expect($response->getStatusCode())->toBe($status, "Route {$number} as {$actor}: expected {$status}, got {$response->getStatusCode()} ".substr((string) $response->getContent(), 0, 300));

        if ($code !== null) {
            expect($response->json('code'))->toBe($code, "Route {$number} as {$actor}");
        }
    }

    /**
     * A platform token issued by signing in with an email identifier.
     *
     * @param  list<string>  $abilities
     */
    function matrixStaffToken(mixed $test, string $email, array $abilities): string
    {
        app('auth')->forgetGuards();

        return $test->withoutToken()
            ->postJson('/api/v1/auth/tokens', ['identifier' => $email, 'password' => UserFactory::PASSWORD, 'login_mode' => 'phone_or_email', 'device_name' => 'Phone', 'abilities' => $abilities])
            ->assertCreated()
            ->json('data.token');
    }

    /**
     * The expected [status, code] of every route for an actor described by
     * the §4.6 columns.
     *
     * @param  array<string, array{0: int, 1: string|null}>  $columns  keys: studio_get, author_writes, review, discard, upload, staff, library, assigned, and optionally per-route overrides as "r<number>"
     * @return array<int, array{0: int, 1: string|null}>
     */
    function matrixExpectations(array $columns): array
    {
        $groups = [
            'studio_get' => MATRIX_STUDIO_GET, 'author_writes' => MATRIX_AUTHOR_WRITES, 'review' => MATRIX_REVIEW, 'discard' => MATRIX_DISCARD,
            'upload' => MATRIX_UPLOAD, 'staff' => MATRIX_STAFF, 'library' => MATRIX_LIBRARY, 'assigned' => MATRIX_ASSIGNED,
        ];
        $expected = [];

        foreach ($groups as $group => $routes) {
            foreach ($routes as $route) {
                $expected[$route] = $columns["r{$route}"] ?? $columns[$group];
            }
        }

        ksort($expected);

        return $expected;
    }

    /**
     * @return array{0: int, 1: string|null}
     */
    function matrixAll(int $status, ?string $code): array
    {
        return [$status, $code];
    }
}

// ---------------------------------------------------------------------------
// Actors refused before any record is read, on every route 1–38
// ---------------------------------------------------------------------------

dataset('uniform actors', [
    'guest',
    'student',
    'guardian',
    'assigned instructor',
    'unassigned instructor',
    'institute admin',
    'institute admin of another institute',
    'global admin',
    'author with a platform:read token',
    'institute admin with an institute:read token',
    'institute admin with a token without institute:read',
    'staff that must change the password',
    'suspended staff',
    'author whose role is revoked directly',
    'author whose last role is revoked through route 3',
]);

it('answers every route 1–38 for the :dataset', function (string $actor) {
    $w = matrixWorld($this);
    $forbidden = matrixAll(403, 'auth.forbidden');
    $notFound = matrixAll(404, 'resource.not_found');
    $ok = matrixAll(200, null);
    $refusedEverywhere = fn (array $answer): array => matrixExpectations(array_fill_keys(['studio_get', 'author_writes', 'review', 'discard', 'upload', 'staff', 'library', 'assigned'], $answer));
    $studioRefused = array_fill_keys(['studio_get', 'author_writes', 'review', 'discard', 'upload', 'staff'], $forbidden);

    [$who, $expected] = match ($actor) {
        'guest' => [null, $refusedEverywhere(matrixAll(401, 'auth.unauthenticated'))],
        'student' => [studentMemberOf($w['institute'], 'stestrafi'), $refusedEverywhere($forbidden)],
        'guardian' => [guardianUser(), matrixExpectations([...$studioRefused, 'library' => $notFound, 'assigned' => $notFound])],
        'assigned instructor' => [$w['teacher'], matrixExpectations([...$studioRefused, 'library' => $forbidden, 'assigned' => $ok])],
        'unassigned instructor' => [instructorMember($w['institute'], '01966666666')[0], matrixExpectations([...$studioRefused, 'library' => $forbidden, 'assigned' => $notFound])],
        'institute admin' => [$w['institute_admin'], matrixExpectations([...$studioRefused, 'library' => $ok, 'assigned' => $forbidden])],
        'institute admin of another institute' => [readyInstitute('01822222222', '054321', 'অন্য বিদ্যালয়', 'Other School')[1], matrixExpectations([...$studioRefused, 'library' => $notFound, 'assigned' => $notFound])],
        'global admin' => [globalAdmin('ga@example.com'), matrixExpectations([
            ...$studioRefused, 'studio_get' => $ok, 'staff' => $ok, 'r2' => matrixAll(201, null), 'library' => $notFound, 'assigned' => $notFound,
        ])],
        'author with a platform:read token' => [matrixStaffToken($this, 'author@example.com', ['platform:read']), matrixExpectations([
            ...$studioRefused, 'studio_get' => $ok, 'library' => $notFound, 'assigned' => $notFound,
        ])],
        'institute admin with an institute:read token' => [issueTokenFor($this, '01811111111', ['institute:read']), matrixExpectations([...$studioRefused, 'library' => $ok, 'assigned' => $forbidden])],
        'institute admin with a token without institute:read' => [issueTokenFor($this, '01811111111', ['institute-applications:read']), $refusedEverywhere($forbidden)],
        'staff that must change the password' => [
            tap(contentStaffUser([RoleKey::ContentAuthor, RoleKey::ContentReviewer], 'first.sign.in@example.com'), fn (User $user) => $user->forceFill(['must_change_password' => true])->save()),
            $refusedEverywhere(matrixAll(403, 'auth.password_change_required')),
        ],
        'suspended staff' => [
            tap(contentStaffUser([RoleKey::ContentAuthor, RoleKey::ContentReviewer], 'suspended@example.com'), fn (User $user) => $user->forceFill(['status' => AccountStatus::Suspended])->save()),
            $refusedEverywhere(matrixAll(403, 'auth.account_suspended')),
        ],
        'author whose role is revoked directly' => (function () use ($w, $notFound, $studioRefused): array {
            $token = matrixStaffToken($this, 'author@example.com', ['platform:read', 'platform:write']);
            PlatformRoleAssignment::query()->where('user_id', $w['author']->id)->update(['revoked_at' => now()]);

            return [$token, matrixExpectations([...$studioRefused, 'library' => $notFound, 'assigned' => $notFound])];
        })(),
        'author whose last role is revoked through route 3' => (function () use ($w, $refusedEverywhere): array {
            $token = matrixStaffToken($this, 'author@example.com', ['platform:read', 'platform:write']);
            actAs($this, globalAdmin('ga@example.com'))->patchJson("/api/v1/admin/content-staff/{$w['author']->id}", [
                'current_password' => UserFactory::PASSWORD,
                'revision' => ContentStaffRevision::of(ContentStaffRevision::assignments([$w['author']->id])->get()),
                'changes' => ['content_author' => false],
            ])->assertOk();

            expect($w['author']->tokens()->count())->toBe(0);

            return [$token, $refusedEverywhere(matrixAll(401, 'auth.unauthenticated'))];
        })(),
    };

    foreach (matrixRoutes($w) as $number => $route) {
        matrixAssert(matrixSend($this, $who, $route), $number, $expected[$number], $actor);
    }

    if ($actor === 'author whose role is revoked directly') {
        expect($w['author']->tokens()->count())->toBe(1);
    }
})->with('uniform actors');

it('changes exactly the two library cells when academics or content_library is paused', function (FeatureKey $paused) {
    $w = matrixWorld($this);
    setFeature($w['institute'], $paused, false, globalAdmin('features@example.com'));
    $feature = matrixAll(403, 'institute.feature_disabled');
    $forbidden = matrixAll(403, 'auth.forbidden');
    $routes = matrixRoutes($w);

    foreach ([
        [$w['institute_admin'], MATRIX_LIBRARY, $feature],
        [$w['institute_admin'], MATRIX_ASSIGNED, $forbidden],
        [$w['teacher'], MATRIX_ASSIGNED, $feature],
        [$w['teacher'], MATRIX_LIBRARY, $forbidden],
        [studentMemberOf($w['institute'], 'stestrafi'), [...MATRIX_LIBRARY, ...MATRIX_ASSIGNED], $forbidden],
    ] as [$user, $numbers, $answer]) {
        foreach ($numbers as $number) {
            $response = matrixSend($this, $user, $routes[$number]);
            matrixAssert($response, $number, $answer, $user->display_name ?? 'member');

            if ($answer === $feature) {
                expect($response->json('feature'))->toBe($paused->value);
            }
        }
    }

    // An out-of-scope record answers the paused feature too: authorization runs first.
    matrixAssert(matrixSend($this, $w['teacher'], ['GET', "/api/v1/institutes/{$w['institute']->id}/my-classes/".newUlid().'/curriculum', []]), 36, $feature, 'instructor');
    matrixAssert(matrixSend($this, $w['institute_admin'], ['GET', "/api/v1/institutes/{$w['institute']->id}/content-library/class-subjects/".newUlid(), []]), 33, $feature, 'institute admin');
})->with([
    'academics' => [FeatureKey::Academics],
    'content_library' => [FeatureKey::ContentLibrary],
]);

// ---------------------------------------------------------------------------
// Content roles, cell by cell
// ---------------------------------------------------------------------------

it('lets an author read the Studio and write only their own drafts', function () {
    $w = matrixWorld($this);
    $author = $w['author'];
    $other = curriculumAuthor('other.author@example.com');
    // The Bangla curriculum's open draft becomes another author's.
    $w['curriculum_draft']->forceFill(['status' => 'discarded', 'discarded_at' => now(), 'discarded_by_user_id' => $author->id])->save();
    $othersDraft = curriculumVersionFor(Curriculum::query()->where('subject_id', subjectId('bangla'))->sole(), $other);
    $othersLesson = lessonDraftVia($this, $other, $w['outline']);
    $inReview = lessonInReviewVia($this, $author, $w['outline']);
    $routes = matrixRoutes($w);
    $forbidden = matrixAll(403, 'auth.forbidden');
    $send = fn (array $route): TestResponse => matrixSend($this, $author, $route);

    foreach (MATRIX_STUDIO_GET as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(200, null), 'author');
    }

    foreach ([...MATRIX_REVIEW, ...MATRIX_STAFF] as $number) {
        matrixAssert($send($routes[$number]), $number, $forbidden, 'author');
    }

    foreach ([...MATRIX_LIBRARY, ...MATRIX_ASSIGNED] as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(404, 'resource.not_found'), 'author');
    }

    // Curriculum: create, a new draft, discard own draft without a reason,
    // save and submit, then the own in-review version cannot be discarded.
    $english = $send($routes[5]);
    matrixAssert($english, 5, matrixAll(201, null), 'author');
    $versions = "/api/v1/admin/curricula/{$english->json('data.id')}/versions";
    $first = $send(['POST', $versions, $routes[7][2]]);
    matrixAssert($first, 7, matrixAll(201, null), 'author');
    matrixAssert($send(['POST', "/api/v1/admin/curriculum-versions/{$first->json('data.id')}/discard", ['version' => $first->json('data.version')]]), 13, matrixAll(200, null), 'author');
    $draft = $send(['POST', $versions, $routes[7][2]])->json('data');
    $saved = $send(['PUT', "/api/v1/admin/curriculum-versions/{$draft['id']}/document", sampleDocument($draft['version'])]);
    matrixAssert($saved, 9, matrixAll(200, null), 'author');
    $submitted = $send(['POST', "/api/v1/admin/curriculum-versions/{$draft['id']}/submit", ['version' => $saved->json('data.version')]]);
    matrixAssert($submitted, 10, matrixAll(200, null), 'author');
    matrixAssert($send(['POST', "/api/v1/admin/curriculum-versions/{$draft['id']}/discard", ['version' => $submitted->json('data.version')]]), 13, matrixAll(409, 'curriculum_version.invalid_transition'), 'author');

    // Another author's curriculum draft.
    $othersPath = "/api/v1/admin/curriculum-versions/{$othersDraft->id}";
    matrixAssert($send(['PUT', "{$othersPath}/document", sampleDocument($othersDraft->version)]), 9, matrixAll(403, 'curriculum_version.author_only'), 'author');
    matrixAssert($send(['POST', "{$othersPath}/submit", ['version' => $othersDraft->version]]), 10, matrixAll(403, 'curriculum_version.author_only'), 'author');
    matrixAssert($send(['POST', "{$othersPath}/discard", ['version' => $othersDraft->version, 'reason' => MATRIX_MESSAGE]]), 13, matrixAll(403, 'curriculum_version.author_only'), 'author');

    // Lessons: create, a new version of the published lesson, save and
    // submit the own draft; discard the own new draft without a reason.
    matrixAssert($send($routes[18]), 18, matrixAll(201, null), 'author');
    $next = $send($routes[19]);
    matrixAssert($next, 19, matrixAll(201, null), 'author');
    matrixAssert($send($routes[21]), 21, matrixAll(200, null), 'author');
    matrixAssert($send([...$routes[22], 2 => ['version' => $w['draft']['version'] + 1]]), 22, matrixAll(200, null), 'author');
    matrixAssert($send(['POST', lessonPath($next->json('data.id'), 'discard'), ['version' => $next->json('data.version')]]), 26, matrixAll(200, null), 'author');
    matrixAssert($send(['POST', lessonPath($inReview['id'], 'discard'), ['version' => $inReview['version']]]), 26, matrixAll(409, 'content_version.invalid_transition'), 'author');

    // Another author's lesson draft.
    matrixAssert($send(['PUT', lessonPath($othersLesson['id'], 'document'), lessonDocument($othersLesson)]), 21, matrixAll(403, 'content_version.author_only'), 'author');
    matrixAssert($send(['POST', lessonPath($othersLesson['id'], 'submit'), ['version' => $othersLesson['version']]]), 22, matrixAll(403, 'content_version.author_only'), 'author');
    matrixAssert($send(['POST', lessonPath($othersLesson['id'], 'discard'), ['version' => $othersLesson['version'], 'reason' => MATRIX_MESSAGE]]), 26, matrixAll(403, 'content_version.author_only'), 'author');

    matrixAssert($send($routes[30]), 30, matrixAll(201, null), 'author');
});

it('lets a reviewer read, review and discard with a reason, but never write or upload', function () {
    $w = matrixWorld($this);
    $reviewer = $w['reviewer'];
    $author = $w['author'];
    $curriculumInReview = inReviewVia($this, $author);
    $lessonInReview = lessonInReviewVia($this, $author, $w['outline']);
    $toPublish = lessonInReviewVia($this, $author, $w['outline']);
    $toDiscard = lessonInReviewVia($this, $author, $w['outline']);
    $routes = matrixRoutes($w);
    $forbidden = matrixAll(403, 'auth.forbidden');
    $send = fn (array $route): TestResponse => matrixSend($this, $reviewer, $route);

    foreach (MATRIX_STUDIO_GET as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(200, null), 'reviewer');
    }

    foreach ([...MATRIX_AUTHOR_WRITES, ...MATRIX_UPLOAD, ...MATRIX_STAFF] as $number) {
        matrixAssert($send($routes[$number]), $number, $forbidden, 'reviewer');
    }

    foreach ([...MATRIX_LIBRARY, ...MATRIX_ASSIGNED] as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(404, 'resource.not_found'), 'reviewer');
    }

    // Discard: drafts and versions in review with a reason; never published.
    $draftPath = "/api/v1/admin/curriculum-versions/{$w['curriculum_draft']->id}/discard";
    $noReason = $send(['POST', $draftPath, ['version' => $w['curriculum_draft']->version]]);
    matrixAssert($noReason, 13, matrixAll(422, 'validation.failed'), 'reviewer');
    expect($noReason->json('errors'))->toHaveKey('reason');
    matrixAssert($send($routes[13]), 13, matrixAll(200, null), 'reviewer');
    matrixAssert($send(['POST', "/api/v1/admin/curriculum-versions/{$w['outline']['version']->id}/discard", ['version' => $w['outline']['version']->version, 'reason' => MATRIX_MESSAGE]]), 13, matrixAll(409, 'curriculum_version.invalid_transition'), 'reviewer');

    $lessonNoReason = $send([...$routes[26], 2 => ['version' => $w['draft']['version']]]);
    matrixAssert($lessonNoReason, 26, matrixAll(422, 'validation.failed'), 'reviewer');
    expect($lessonNoReason->json('errors'))->toHaveKey('reason');
    matrixAssert($send($routes[26]), 26, matrixAll(200, null), 'reviewer');
    matrixAssert($send(['POST', lessonPath($toDiscard['id'], 'discard'), ['version' => $toDiscard['version'], 'reason' => MATRIX_MESSAGE]]), 26, matrixAll(200, null), 'reviewer');
    matrixAssert($send(['POST', lessonPath($w['published']['id'], 'discard'), ['version' => $w['published']['version'], 'reason' => MATRIX_MESSAGE]]), 26, matrixAll(409, 'content_version.invalid_transition'), 'reviewer');

    // Review of other staff's versions.
    matrixAssert($send(['POST', lessonPath($lessonInReview['id'], 'request-changes'), ['version' => $lessonInReview['version'], 'message' => MATRIX_MESSAGE]]), 23, matrixAll(200, null), 'reviewer');
    matrixAssert($send(['POST', lessonPath($toPublish['id'], 'publish'), ['version' => $toPublish['version']]]), 24, matrixAll(200, null), 'reviewer');
    matrixAssert($send($routes[25]), 25, matrixAll(200, null), 'reviewer');

    $curriculumPath = "/api/v1/admin/curriculum-versions/{$curriculumInReview['id']}";
    $changes = $send(['POST', "{$curriculumPath}/request-changes", ['version' => $curriculumInReview['version'], 'message' => MATRIX_MESSAGE]]);
    matrixAssert($changes, 11, matrixAll(200, null), 'reviewer');
    $resubmitted = actAs($this, $author)->postJson("{$curriculumPath}/submit", ['version' => $changes->json('data.version')])->assertOk()->json('data');
    matrixAssert($send(['POST', "{$curriculumPath}/publish", ['version' => $resubmitted['version']]]), 12, matrixAll(200, null), 'reviewer');
});

it('lets an author who also reviews write their own versions and review only other staff\'s', function () {
    $w = matrixWorld($this);
    $dual = contentDual();
    $author = $w['author'];
    $ownCurriculum = inReviewVia($this, $dual);
    $ownDraft = lessonDraftVia($this, $dual, $w['outline']);
    $ownInReview = lessonInReviewVia($this, $dual, $w['outline']);
    $ownPublished = publishedLessonVia($this, $dual, $w['reviewer'], $w['outline']);
    $othersInReview = lessonInReviewVia($this, $author, $w['outline']);
    $othersToPublish = lessonInReviewVia($this, $author, $w['outline']);
    $othersToDiscard = lessonInReviewVia($this, $author, $w['outline']);
    $routes = matrixRoutes($w);
    $send = fn (array $route): TestResponse => matrixSend($this, $dual, $route);

    foreach (MATRIX_STUDIO_GET as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(200, null), 'author + reviewer');
    }

    foreach (MATRIX_STAFF as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(403, 'auth.forbidden'), 'author + reviewer');
    }

    foreach ([...MATRIX_LIBRARY, ...MATRIX_ASSIGNED] as $number) {
        matrixAssert($send($routes[$number]), $number, matrixAll(404, 'resource.not_found'), 'author + reviewer');
    }

    // Writes: as an author.
    matrixAssert($send(['PUT', lessonPath($ownDraft['id'], 'document'), lessonDocument($ownDraft)]), 21, matrixAll(200, null), 'author + reviewer');
    matrixAssert($send($routes[21]), 21, matrixAll(403, 'content_version.author_only'), 'author + reviewer');
    matrixAssert($send($routes[9]), 9, matrixAll(403, 'curriculum_version.author_only'), 'author + reviewer');
    matrixAssert($send($routes[30]), 30, matrixAll(201, null), 'author + reviewer');

    // Own versions are never reviewed by their author.
    $ownLesson = fn (string $action, array $body = []): array => ['POST', lessonPath($ownInReview['id'], $action), ['version' => $ownInReview['version'], ...$body]];
    matrixAssert($send($ownLesson('request-changes', ['message' => MATRIX_MESSAGE])), 23, matrixAll(403, 'content_version.self_review_forbidden'), 'author + reviewer');
    matrixAssert($send($ownLesson('publish')), 24, matrixAll(403, 'content_version.self_review_forbidden'), 'author + reviewer');
    $ownCurriculumPath = "/api/v1/admin/curriculum-versions/{$ownCurriculum['id']}";
    matrixAssert($send(['POST', "{$ownCurriculumPath}/request-changes", ['version' => $ownCurriculum['version'], 'message' => MATRIX_MESSAGE]]), 11, matrixAll(403, 'curriculum_version.self_review_forbidden'), 'author + reviewer');
    matrixAssert($send(['POST', "{$ownCurriculumPath}/publish", ['version' => $ownCurriculum['version']]]), 12, matrixAll(403, 'curriculum_version.self_review_forbidden'), 'author + reviewer');

    // Other staff's versions are reviewed; the own published lesson may be withdrawn.
    matrixAssert($send(['POST', lessonPath($othersInReview['id'], 'request-changes'), ['version' => $othersInReview['version'], 'message' => MATRIX_MESSAGE]]), 23, matrixAll(200, null), 'author + reviewer');
    matrixAssert($send(['POST', lessonPath($othersToPublish['id'], 'publish'), ['version' => $othersToPublish['version']]]), 24, matrixAll(200, null), 'author + reviewer');
    matrixAssert($send(['POST', lessonPath($ownPublished['id'], 'withdraw'), ['version' => $ownPublished['version'], 'reason' => MATRIX_MESSAGE]]), 25, matrixAll(200, null), 'author + reviewer');

    // Discard: the own draft without a reason; any draft or version in review with one.
    $saved = $this->getJson(lessonPath($ownDraft['id']))->assertOk()->json('data');
    matrixAssert($send(['POST', lessonPath($ownDraft['id'], 'discard'), ['version' => $saved['version']]]), 26, matrixAll(200, null), 'author + reviewer');
    matrixAssert($send($routes[26]), 26, matrixAll(200, null), 'author + reviewer');
    matrixAssert($send(['POST', lessonPath($othersToDiscard['id'], 'discard'), ['version' => $othersToDiscard['version'], 'reason' => MATRIX_MESSAGE]]), 26, matrixAll(200, null), 'author + reviewer');
    matrixAssert($send($routes[13]), 13, matrixAll(200, null), 'author + reviewer');
});
