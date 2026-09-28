<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\AcademicLevel;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\ContentProblems;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumOutline;
use Closure;
use Illuminate\Support\Collection;

/**
 * The institute library shapes (spec §7 library.ts): LibraryClassSubjectRow,
 * LibrarySubject with its chapters, topics and concept groups, and
 * LibraryLessonSummary.
 *
 * Only the current published curriculum version is shown (`curriculum:
 * null` when there is none), in the curriculum's own resolved language
 * (§5.10). Lessons are the ones placed under that version (§5.9): under
 * the topic of the same lineage, with that topic's exercise of the same
 * lineage, and the lesson's own pages only when it is pinned to the current
 * version; concept-anchored lessons under each of their concepts. Each
 * lesson title is in the lesson's own resolved language.
 *
 * With a textbook page, only topics whose range contains it or that have an
 * exercise or lesson on it are kept, each with only the exercises and
 * lessons on that page, and there are no concept groups. Chapters come by
 * number, topics by position, lessons by exercise page, exercise position
 * and publication time. Text is plain text.
 */
final class LibraryPresenter
{
    /**
     * A LibraryClassSubjectRef.
     *
     * @return array<string, mixed>
     */
    public static function classSubject(ClassSubject $classSubject): array
    {
        $classSubject->loadMissing(['subject', 'sessionClass.level', 'sessionClass.session']);
        /** @var AcademicSession $session */
        $session = $classSubject->sessionClass->session;
        /** @var AcademicLevel $level */
        $level = $classSubject->sessionClass->level;

        return [
            'id' => $classSubject->id,
            'session' => ['id' => $session->id, 'name' => $session->name, 'status' => $session->status->value],
            'level' => AcademicPresenter::level($level),
            'subject' => AcademicPresenter::subject($classSubject->subject),
        ];
    }

    /**
     * A LibraryClassSubjectRow.
     *
     * @param  array<string, mixed>  $classSubject  a LibraryClassSubjectRef
     * @return array<string, mixed>
     */
    public static function row(array $classSubject, ?Curriculum $curriculum, ?CurriculumVersion $current, string $requestedLocale, LessonPlacement $placement): array
    {
        return ['class_subject' => $classSubject, 'curriculum' => self::rowCurriculum($curriculum, $current, $requestedLocale, $placement)];
    }

    /**
     * The `curriculum` part of a LibraryClassSubjectRow. It depends only on
     * the curriculum, so a list computes it once per curriculum.
     *
     * @return array<string, mixed>|null
     */
    public static function rowCurriculum(?Curriculum $curriculum, ?CurriculumVersion $current, string $requestedLocale, LessonPlacement $placement): ?array
    {
        if ($curriculum === null || $current === null) {
            return null;
        }

        $outline = CurriculumOutline::load($current);
        $locale = LocaleResolver::curriculum($outline, $requestedLocale)['locale'];

        return [
            'curriculum_id' => $curriculum->id,
            'version_id' => $current->id,
            'textbook_title' => LocaleResolver::pick($outline['textbook_title'], $locale) ?? '',
            'textbook_edition' => $current->textbook_edition,
            'published_at' => $current->published_at?->toIso8601String(),
            'lesson_count' => count($placement->placedContentIds($curriculum->id, $current->id)),
        ];
    }

    /**
     * @param  array<string, mixed>  $classSubject  a LibraryClassSubjectRef
     * @return array<string, mixed>
     */
    public static function subject(
        array $classSubject,
        ?InstructorAssignment $assignment,
        ?int $textbookPage,
        ?Curriculum $curriculum,
        ?CurriculumVersion $current,
        string $requestedLocale,
        LessonPlacement $placement,
    ): array {
        return [
            'class_subject' => $classSubject,
            'assignment' => $assignment === null ? null : [
                'id' => $assignment->id,
                'section' => ['id' => $assignment->section->id, 'name' => $assignment->section->name],
            ],
            'textbook_page' => $textbookPage,
            'curriculum' => $curriculum === null || $current === null ? null
                : self::curriculum($curriculum, $current, $textbookPage, $requestedLocale, $placement),
        ];
    }

    /**
     * A LessonDelivery through DeliveryPresenter, with the textbook
     * reference of the placement in the current version: its topic and
     * exercise of the same lineage, and the lesson's own pages only when it
     * is pinned to that version.
     *
     * @param  array{current: CurriculumVersion, version: ContentVersion, topic: object{topic_id: string, exercise_id: string|null}|null}  $placed  LibraryScope::lesson()
     * @param  Closure(MediaAsset): string  $mediaUrl
     * @return array<string, mixed>
     */
    public static function lesson(array $placed, string $requestedLocale, Closure $mediaUrl): array
    {
        ['current' => $current, 'version' => $version, 'topic' => $topic] = $placed;
        $pinned = $version->curriculum_version_id === $current->id;
        $textbook = $version->anchor === ContentAnchor::Concept || $topic === null ? null : DeliveryPresenter::textbook(
            $current,
            CurriculumTopic::query()->find($topic->topic_id),
            $topic->exercise_id === null ? null : CurriculumExercise::query()->find($topic->exercise_id),
            $pinned ? $version->page_start : null,
            $pinned ? $version->page_end : null,
            $requestedLocale,
        );

        return DeliveryPresenter::lesson($version, $requestedLocale, $textbook, $mediaUrl);
    }

    /**
     * @return array<string, mixed>
     */
    private static function curriculum(Curriculum $curriculum, CurriculumVersion $current, ?int $page, string $requestedLocale, LessonPlacement $placement): array
    {
        $outline = CurriculumOutline::load($current);
        $locale = LocaleResolver::curriculum($outline, $requestedLocale)['locale'];
        $topicRows = $placement->topicPlacements($curriculum->id, $current->id);
        $conceptRows = $page === null ? $placement->conceptPlacements($curriculum->id, $current->id) : new Collection;

        $versions = ContentVersion::query()
            ->whereKey($topicRows->pluck('content_version_id')->merge($conceptRows->pluck('content_version_id'))->unique()->values()->all())
            ->with('content')
            ->get()
            ->keyBy('id');
        $summarize = self::summarizer($versions, $current, $requestedLocale);

        $exercises = [];
        $concepts = [];

        foreach ($outline['chapters'] as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                foreach ($topic['exercises'] as $exercise) {
                    $exercises[$exercise['id']] = $exercise;
                }
            }
        }

        foreach ($outline['concepts'] as $concept) {
            $concepts[$concept['key']] = $concept;
        }

        $lessonsByTopic = [];

        foreach ($topicRows as $row) {
            $version = $versions->get($row->content_version_id);

            if ($version !== null) {
                $exercise = $row->exercise_id === null ? null : ($exercises[$row->exercise_id] ?? null);
                $lessonsByTopic[$row->topic_id][] = [
                    'summary' => $summarize($version, $exercise),
                    'sort' => [$exercise === null ? 0 : 1, $exercise['page_number'] ?? 0, $exercise['position'] ?? 0, $version->published_at?->getTimestamp() ?? 0, $version->content_id],
                ];
            }
        }

        $chapters = [];

        foreach ($outline['chapters'] as $chapter) {
            $topics = [];

            foreach ($chapter['topics'] as $topic) {
                $node = self::topic($topic, $concepts, $lessonsByTopic[$topic['id']] ?? [], $page, $locale);

                if ($node !== null) {
                    $topics[] = $node;
                }
            }

            if ($page !== null && $topics === []) {
                continue;
            }

            $chapters[] = [
                'id' => $chapter['id'],
                'lineage_id' => $chapter['lineage_id'],
                'number' => $chapter['number'],
                'title' => LocaleResolver::pick($chapter['title'], $locale) ?? '',
                'page_start' => $chapter['page_start'],
                'page_end' => $chapter['page_end'],
                'topics' => $topics,
            ];
        }

        return [
            'curriculum_id' => $curriculum->id,
            'version_id' => $current->id,
            'version_number' => $current->version_number,
            'textbook_title' => LocaleResolver::pick($outline['textbook_title'], $locale) ?? '',
            'textbook_edition' => $current->textbook_edition,
            'section_term' => $current->section_term->value,
            'published_at' => $current->published_at?->toIso8601String(),
            'locale' => $locale,
            'chapters' => $chapters,
            'concept_lessons' => $page === null ? self::conceptGroups($outline['concepts'], $conceptRows, $versions, $locale, $summarize) : [],
        ];
    }

    /**
     * A LibraryTopic, or null when a textbook page is given and the topic
     * has nothing on it.
     *
     * @param  array<string, mixed>  $topic  a CurriculumOutline topic
     * @param  array<string, array<string, mixed>>  $concepts  outline concepts by key
     * @param  list<array{summary: array<string, mixed>, sort: list<mixed>}>  $lessons
     * @return array<string, mixed>|null
     */
    private static function topic(array $topic, array $concepts, array $lessons, ?int $page, string $locale): ?array
    {
        usort($lessons, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        $lessons = array_column($lessons, 'summary');
        $exercises = $topic['exercises'];

        if ($page !== null) {
            $contains = self::contains($topic['page_start'], $topic['page_end'], $page);
            $exercises = array_values(array_filter($exercises, fn (array $exercise): bool => $exercise['page_number'] === $page));
            $lessons = array_values(array_filter($lessons, fn (array $lesson): bool => self::contains($lesson['page_start'], $lesson['page_end'], $page)
                || ($lesson['exercise'] !== null && $lesson['exercise']['page_number'] === $page)
                || ($lesson['page_start'] === null && $lesson['exercise'] === null && $contains)));

            if (! $contains && $exercises === [] && $lessons === []) {
                return null;
            }
        }

        return [
            'id' => $topic['id'],
            'lineage_id' => $topic['lineage_id'],
            'position' => $topic['position'],
            'title' => LocaleResolver::pick($topic['title'], $locale) ?? '',
            'page_start' => $topic['page_start'],
            'page_end' => $topic['page_end'],
            'exercises' => array_map(fn (array $exercise): array => [
                'id' => $exercise['id'],
                'lineage_id' => $exercise['lineage_id'],
                'page_number' => $exercise['page_number'],
                'label' => $exercise['label'],
            ], $exercises),
            'concepts' => array_values(array_filter(array_map(fn (array $link): ?array => isset($concepts[$link['key']]) ? [
                'learning_concept_id' => $concepts[$link['key']]['learning_concept_id'],
                'key' => $link['key'],
                'name' => LocaleResolver::pick($concepts[$link['key']]['name'], $locale) ?? '',
                'relation' => $link['relation'],
            ] : null, $topic['concepts']))),
            'lessons' => $lessons,
        ];
    }

    /**
     * The concepts of the current version (in its order) that have placed
     * concept-anchored lessons.
     *
     * @param  list<array<string, mixed>>  $concepts
     * @param  Collection<int, object>  $rows
     * @param  Collection<string, ContentVersion>  $versions
     * @param  Closure(ContentVersion, array<string, mixed>|null): array<string, mixed>  $summarize
     * @return list<array<string, mixed>>
     */
    private static function conceptGroups(array $concepts, Collection $rows, Collection $versions, string $locale, Closure $summarize): array
    {
        $byConcept = [];

        foreach ($rows as $row) {
            $version = $versions->get($row->content_version_id);

            if ($version !== null) {
                $byConcept[$row->learning_concept_id][] = [
                    'summary' => $summarize($version, null),
                    'sort' => [$version->published_at?->getTimestamp() ?? 0, $version->content_id],
                ];
            }
        }

        $groups = [];

        foreach ($concepts as $concept) {
            $lessons = $byConcept[$concept['learning_concept_id']] ?? [];

            if ($lessons === []) {
                continue;
            }

            usort($lessons, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
            $groups[] = [
                'learning_concept_id' => $concept['learning_concept_id'],
                'key' => $concept['key'],
                'name' => LocaleResolver::pick($concept['name'], $locale) ?? '',
                'role' => $concept['role'],
                'level_number' => $concept['level_number'],
                'lessons' => array_column($lessons, 'summary'),
            ];
        }

        return $groups;
    }

    /**
     * Builds LibraryLessonSummary entries for the placed versions: the titles
     * and variants of every version are read in two queries, and each
     * lesson's language is resolved once, however many topics or concepts
     * it is placed under.
     *
     * @param  Collection<string, ContentVersion>  $versions
     * @return Closure(ContentVersion, array<string, mixed>|null): array<string, mixed>
     */
    private static function summarizer(Collection $versions, CurriculumVersion $current, string $requestedLocale): Closure
    {
        $ids = array_map('strval', $versions->keys()->all());
        $titles = ContentPresenter::titles($ids);
        $variants = ContentPresenter::variantsOf($ids);
        $locales = [];

        return function (ContentVersion $version, ?array $exercise) use ($current, $requestedLocale, $titles, $variants, &$locales): array {
            $title = $titles[$version->id] ?? ['bn' => null, 'en' => null];
            $locales[$version->id] ??= self::lessonLocale($version, $title, $requestedLocale);

            return self::summary($version, $current, $exercise, $title, $locales[$version->id], $variants[$version->id] ?? []);
        };
    }

    /**
     * A LibraryLessonSummary: the lesson's own pages only when it is pinned
     * to the current version, and the current version's exercise.
     *
     * @param  array<string, mixed>|null  $exercise  a CurriculumOutline exercise of the current version
     * @param  array{bn: string|null, en: string|null}  $title
     * @param  list<string>  $variants
     * @return array<string, mixed>
     */
    private static function summary(ContentVersion $version, CurriculumVersion $current, ?array $exercise, array $title, string $lessonLocale, array $variants): array
    {
        $pinned = $version->curriculum_version_id === $current->id;

        return [
            'content_id' => $version->content_id,
            'kind' => $version->content->kind->value,
            'title' => LocaleResolver::pick($title, $lessonLocale) ?? '',
            'page_start' => $pinned ? $version->page_start : null,
            'page_end' => $pinned ? $version->page_end : null,
            'exercise' => $exercise === null ? null : ['id' => $exercise['id'], 'page_number' => $exercise['page_number'], 'label' => $exercise['label']],
            'variants' => $variants,
            'estimated_minutes' => $version->estimated_minutes,
        ];
    }

    /**
     * The language the lesson itself is delivered in (§5.10): Bangla unless
     * English is requested and the version is complete in it. A version
     * without an English title is never complete in English, so its blocks
     * are not loaded.
     *
     * @param  array{bn: string|null, en: string|null}  $title
     */
    private static function lessonLocale(ContentVersion $version, array $title, string $requestedLocale): string
    {
        if ($requestedLocale !== 'en' || $title['en'] === null) {
            return LocaleResolver::FALLBACK;
        }

        return LocaleResolver::lesson(ContentProblems::state($version, ContentSnapshot::load($version)), $requestedLocale)['locale'];
    }

    private static function contains(?int $start, ?int $end, int $page): bool
    {
        return $start !== null && $end !== null && $start <= $page && $page <= $end;
    }
}
