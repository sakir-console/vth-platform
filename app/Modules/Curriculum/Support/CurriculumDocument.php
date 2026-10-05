<?php

namespace App\Modules\Curriculum\Support;

use App\Support\Text\PlainText;
use Illuminate\Validation\ValidationException;

/**
 * A curriculum document as sent by the Studio (CurriculumDocumentInput),
 * after the Form Request's rules: texts cleaned (§5.7), labels normalised,
 * ids lower-cased, and every rule that needs no database checked with hash
 * sets (never with Laravel's `distinct` rule, which is quadratic over
 * wildcards). Each entry keeps its request path, so later refusals (ids that
 * do not belong to the version) name the exact field.
 *
 * Phase 5 (spec §5.1, D-201): the optional `misconceptions` list (null
 * when the key is absent, [] for none; list order is the position). Keys
 * are distinct, each concept is a concept key of this document with at
 * most `per_concept_max` misconceptions, and the four texts are cleaned
 * before their length rules.
 */
final class CurriculumDocument
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /**
     * @param  array{bn: string|null, en: string|null}  $textbookTitle
     * @param  list<array<string, mixed>>  $chapters
     * @param  list<array<string, mixed>>  $concepts
     * @param  list<array{concept: string, requires: string, path: string}>  $prerequisites
     * @param  list<array<string, mixed>>|null  $misconceptions  null when the key is absent
     */
    private function __construct(
        public readonly string $textbookEdition,
        public readonly string $sectionTerm,
        public readonly ?int $pageCount,
        public readonly array $textbookTitle,
        public array $chapters,
        public array $concepts,
        public array $prerequisites,
        public ?array $misconceptions = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input  the validated request body
     *
     * @throws ValidationException
     */
    public static function parse(array $input): self
    {
        $document = new self(
            PlainText::clean((string) $input['textbook_edition']),
            (string) $input['section_term'],
            isset($input['page_count']) ? (int) $input['page_count'] : null,
            self::text($input['textbook_title'] ?? []),
            [],
            [],
            [],
        );

        if ($document->textbookEdition === '') {
            $document->fail('textbook_edition', self::message('required', 'textbook_edition'));
        }

        $document->readChapters($input['chapters'] ?? []);
        $document->readConcepts($input['concepts'] ?? []);
        $document->checkTopicConcepts();
        $document->readPrerequisites($input['prerequisites'] ?? []);

        if (array_key_exists('misconceptions', $input) && is_array($input['misconceptions'])) {
            $document->readMisconceptions($input['misconceptions']);
        }

        if ($document->errors !== []) {
            throw ValidationException::withMessages($document->errors);
        }

        return $document;
    }

    /**
     * Ids the client sent, by kind, with the path of each id.
     *
     * @return array{chapters: array<string, string>, topics: array<string, string>, exercises: array<string, string>}
     */
    public function sentIds(): array
    {
        $ids = ['chapters' => [], 'topics' => [], 'exercises' => []];

        foreach ($this->chapters as $chapter) {
            if ($chapter['id'] !== null) {
                $ids['chapters'][$chapter['id']] = $chapter['path'].'.id';
            }

            foreach ($chapter['topics'] as $topic) {
                if ($topic['id'] !== null) {
                    $ids['topics'][$topic['id']] = $topic['path'].'.id';
                }

                foreach ($topic['exercises'] as $exercise) {
                    if ($exercise['id'] !== null) {
                        $ids['exercises'][$exercise['id']] = $exercise['path'].'.id';
                    }
                }
            }
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    public function conceptKeys(): array
    {
        return array_map(fn (array $concept): string => $concept['key'], $this->concepts);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function edges(): array
    {
        return array_map(fn (array $edge): array => [$edge['concept'], $edge['requires']], $this->prerequisites);
    }

    /**
     * @param  list<array<string, mixed>>  $chapters
     */
    private function readChapters(array $chapters): void
    {
        $numbers = [];
        $chapterIds = [];
        $topicIds = [];
        $exerciseIds = [];

        foreach (array_values($chapters) as $c => $chapter) {
            $path = "chapters.{$c}";
            $number = (int) $chapter['number'];
            $id = self::id($chapter['id'] ?? null);

            if (isset($numbers[$number])) {
                $this->fail("{$path}.number", self::message('distinct', 'number'));
            }

            $numbers[$number] = true;
            $this->distinctId($chapterIds, $id, "{$path}.id");

            $topics = [];

            foreach (array_values($chapter['topics'] ?? []) as $t => $topic) {
                $topicPath = "{$path}.topics.{$t}";
                $topicId = self::id($topic['id'] ?? null);
                $this->distinctId($topicIds, $topicId, "{$topicPath}.id");

                $exercises = [];
                $pairs = [];

                foreach (array_values($topic['exercises'] ?? []) as $e => $exercise) {
                    $exercisePath = "{$topicPath}.exercises.{$e}";
                    $exerciseId = self::id($exercise['id'] ?? null);
                    $this->distinctId($exerciseIds, $exerciseId, "{$exercisePath}.id");
                    $label = ExerciseLabel::normalize((string) $exercise['label']);
                    $page = (int) $exercise['page_number'];

                    if ($label === null) {
                        $this->fail("{$exercisePath}.label", __('curriculum.validation.label_format'));
                    } elseif (isset($pairs[$page."\n".$label])) {
                        $this->fail("{$exercisePath}.label", self::message('distinct', 'label'));
                    } else {
                        $pairs[$page."\n".$label] = true;
                    }

                    $exercises[] = ['id' => $exerciseId, 'page_number' => $page, 'label' => (string) $label, 'position' => $e + 1, 'path' => $exercisePath];
                }

                $links = [];

                foreach (array_values($topic['concepts'] ?? []) as $j => $link) {
                    $links[] = ['key' => (string) $link['key'], 'relation' => (string) $link['relation'], 'path' => "{$topicPath}.concepts.{$j}"];
                }

                $topics[] = [
                    'id' => $topicId,
                    'position' => $t + 1,
                    'page_start' => self::page($topic['page_start'] ?? null),
                    'page_end' => self::page($topic['page_end'] ?? null),
                    'title' => self::text($topic['title'] ?? []),
                    'exercises' => $exercises,
                    'concepts' => $links,
                    'path' => $topicPath,
                ];
            }

            $this->chapters[] = [
                'id' => $id,
                'number' => $number,
                'page_start' => self::page($chapter['page_start'] ?? null),
                'page_end' => self::page($chapter['page_end'] ?? null),
                'title' => self::text($chapter['title'] ?? []),
                'topics' => $topics,
                'path' => $path,
            ];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $concepts
     */
    private function readConcepts(array $concepts): void
    {
        $keys = [];

        foreach (array_values($concepts) as $n => $concept) {
            $key = (string) $concept['key'];

            if (isset($keys[$key])) {
                $this->fail("concepts.{$n}.key", self::message('distinct', 'key'));
            }

            $keys[$key] = true;
            $this->concepts[] = [
                'key' => $key,
                'role' => (string) $concept['role'],
                'level_number' => isset($concept['level_number']) ? (int) $concept['level_number'] : null,
                'position' => $n + 1,
                'name' => self::text($concept['name'] ?? []),
                'description' => self::text($concept['description'] ?? []),
                'path' => "concepts.{$n}",
            ];
        }
    }

    private function checkTopicConcepts(): void
    {
        $roles = array_column($this->concepts, 'role', 'key');
        $introducedBy = [];

        foreach ($this->chapters as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                $seen = [];

                foreach ($topic['concepts'] as $link) {
                    $key = $link['key'];

                    if (! isset($roles[$key])) {
                        $this->fail($link['path'].'.key', __('curriculum.validation.unknown_concept'));

                        continue;
                    }

                    if (isset($seen[$key])) {
                        $this->fail($link['path'].'.key', self::message('distinct', 'key'));

                        continue;
                    }

                    $seen[$key] = true;

                    if ($link['relation'] !== 'introduces') {
                        continue;
                    }

                    if ($roles[$key] !== 'taught') {
                        $this->fail($link['path'].'.relation', __('curriculum.validation.introduces_taught_only'));
                    } elseif (isset($introducedBy[$key])) {
                        $this->fail($link['path'].'.relation', __('curriculum.validation.introduced_twice'));
                    } else {
                        $introducedBy[$key] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $prerequisites
     */
    private function readPrerequisites(array $prerequisites): void
    {
        $keys = array_flip($this->conceptKeys());
        $pairs = [];

        foreach (array_values($prerequisites) as $n => $edge) {
            $path = "prerequisites.{$n}";
            $concept = (string) $edge['concept'];
            $requires = (string) $edge['requires'];
            $known = true;

            foreach (['concept' => $concept, 'requires' => $requires] as $field => $key) {
                if (! isset($keys[$key])) {
                    $this->fail("{$path}.{$field}", __('curriculum.validation.unknown_concept'));
                    $known = false;
                }
            }

            if (! $known) {
                continue;
            }

            if ($concept === $requires) {
                $this->fail("{$path}.requires", __('curriculum.validation.same_concept'));

                continue;
            }

            if (isset($pairs[$concept."\n".$requires])) {
                $this->fail("{$path}.requires", self::message('distinct', 'requires'));

                continue;
            }

            $pairs[$concept."\n".$requires] = true;
            $this->prerequisites[] = ['concept' => $concept, 'requires' => $requires, 'path' => $path];
        }
    }

    /**
     * @param  array<array-key, mixed>  $misconceptions
     */
    private function readMisconceptions(array $misconceptions): void
    {
        $concepts = array_flip($this->conceptKeys());
        $limits = (array) config('vth.misconceptions');
        $perConcept = (int) $limits['per_concept_max'];
        $maxima = [
            'title' => (int) $limits['title_max'],
            'learner_title' => (int) $limits['learner_title_max'],
            'teacher_tip' => (int) $limits['teacher_tip_max'],
            'guardian_tip' => (int) $limits['guardian_tip_max'],
        ];
        $keys = [];
        $counts = [];
        $this->misconceptions = [];

        foreach (array_values($misconceptions) as $n => $misconception) {
            $path = "misconceptions.{$n}";
            $key = (string) $misconception['key'];
            $concept = (string) $misconception['concept'];

            if (isset($keys[$key])) {
                $this->fail("{$path}.key", self::message('distinct', 'misconception_key'));
            }

            $keys[$key] = true;

            if (! isset($concepts[$concept])) {
                $this->fail("{$path}.concept", __('curriculum.validation.unknown_concept'));
            } elseif (($counts[$concept] = ($counts[$concept] ?? 0) + 1) > $perConcept) {
                $this->fail("{$path}.concept", __('curriculum.validation.misconceptions_per_concept', ['max' => $perConcept]));
            }

            $entry = ['key' => $key, 'concept' => $concept, 'position' => $n + 1, 'path' => $path];

            foreach ($maxima as $field => $max) {
                $entry[$field] = self::text($misconception[$field] ?? []);

                foreach (['bn', 'en'] as $locale) {
                    if ($entry[$field][$locale] !== null && mb_strlen($entry[$field][$locale]) > $max) {
                        $this->fail("{$path}.{$field}.{$locale}", self::message('max.string', $field, ['max' => (string) $max]));
                    }
                }
            }

            $this->misconceptions[] = $entry;
        }
    }

    /**
     * @param  array<string, true>  $seen
     */
    private function distinctId(array &$seen, ?string $id, string $path): void
    {
        if ($id === null) {
            return;
        }

        if (isset($seen[$id])) {
            $this->fail($path, self::message('distinct', 'id'));

            return;
        }

        $seen[$id] = true;
    }

    private function fail(string $path, string $message): void
    {
        $this->errors[$path][] = $message;
    }

    /**
     * @param  array<string, string>  $replace
     */
    public static function message(string $rule, string $field, array $replace = []): string
    {
        return (string) __('validation.'.$rule, ['attribute' => __('curriculum.fields.'.$field), ...$replace]);
    }

    private static function id(mixed $id): ?string
    {
        return is_string($id) && $id !== '' ? strtolower($id) : null;
    }

    private static function page(mixed $page): ?int
    {
        return $page === null ? null : (int) $page;
    }

    /**
     * @param  array<string, mixed>|mixed  $text
     * @return array{bn: string|null, en: string|null}
     */
    private static function text(mixed $text): array
    {
        $text = is_array($text) ? $text : [];

        return [
            'bn' => PlainText::cleanOrNull(isset($text['bn']) ? (string) $text['bn'] : null),
            'en' => PlainText::cleanOrNull(isset($text['en']) ? (string) $text['en'] : null),
        ];
    }
}
