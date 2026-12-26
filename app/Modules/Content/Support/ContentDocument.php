<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Checks\CheckQuestionDocument;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Slides\SceneMedia;
use App\Modules\Content\Slides\SlideDocument;
use App\Support\Text\PlainText;
use Illuminate\Validation\ValidationException;

/**
 * A whole lesson document (ContentDocumentInput, spec §5.5) after the rules
 * that need no database: every block is checked against its type's schema
 * (BlockSchema) and cleaned, non-null block ids are distinct across the five
 * variants and concept ids are distinct (both with hash sets, the second
 * occurrence is refused at its own path). Server-owned fields are refused
 * wherever they appear. Everything that needs the database (ids belonging
 * to the version, media, anchors) is checked by SaveContentDocument.
 *
 * Phase 4 (spec §5.1): the optional keys `check_questions` and `slides`.
 * Absent (null here) means the stored questions or slides stay unchanged;
 * present means the whole list (CheckQuestionDocument, SlideDocument).
 *
 * Phase 5 (spec §5.2, D-202, D-203): the rules depend on the content kind.
 * A question set holds up to 20 questions and no explanation (every block
 * and slide list empty); a practice set may carry `practice_target`
 * (absent = unchanged, null = none), which no other kind may send. Links
 * of wrong options and wrong numbers are parsed by CheckQuestionDocument.
 */
final class ContentDocument
{
    /** Server-owned fields, refused in the document and in every block. */
    public const PROHIBITED = ['lineage_id', 'status', 'author_user_id', 'curriculum_version_id', 'content_id', 'version_number', 'document_sha256'];

    private const BLOCK_KEYS = ['id', 'type', 'settings', 'image_media_id', 'translations'];

    /**
     * @param  array{bn: string|null, en: string|null}  $title
     * @param  array{bn: string|null, en: string|null}  $summary
     * @param  list<string>  $conceptIds
     * @param  array<string, list<array<string, mixed>>>  $variants  blocks by variant value
     * @param  list<array<string, mixed>>|null  $checkQuestions  null when the key is absent
     * @param  array<string, list<array<string, mixed>>>|null  $slides  slides by variant, null when the key is absent
     * @param  bool  $practiceTargetPresent  whether the document has the `practice_target` key
     * @param  string|null  $practiceTarget  the target's registry id (null: none)
     */
    private function __construct(
        public readonly array $title,
        public readonly array $summary,
        public readonly ?string $topicId,
        public readonly ?string $exerciseId,
        public readonly array $conceptIds,
        public readonly ?int $pageStart,
        public readonly ?int $pageEnd,
        public readonly ?int $estimatedMinutes,
        public readonly array $variants,
        public readonly ?array $checkQuestions = null,
        public readonly ?array $slides = null,
        public readonly bool $practiceTargetPresent = false,
        public readonly ?string $practiceTarget = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input  the request input after its rules passed
     * @param  string  $kind  the content kind (ContentKind value)
     *
     * @throws ValidationException
     */
    public static function parse(array $input, string $kind = 'lesson'): self
    {
        $errors = [];
        $conceptIds = [];
        $seenConcepts = [];

        foreach (array_values((array) ($input['learning_concept_ids'] ?? [])) as $index => $id) {
            $id = strtolower((string) $id);

            if (isset($seenConcepts[$id])) {
                $errors['learning_concept_ids.'.$index][] = BlockSchema::message('distinct', 'learning_concept_ids');

                continue;
            }

            $seenConcepts[$id] = true;
            $conceptIds[] = $id;
        }

        $variants = [];
        $seenBlocks = [];

        foreach (Variant::values() as $variant) {
            $variants[$variant] = [];

            foreach (array_values((array) ($input['variants'][$variant] ?? [])) as $index => $block) {
                $parsed = self::block($block, "variants.{$variant}.{$index}", $errors);

                if ($parsed === null) {
                    continue;
                }

                if ($parsed['id'] !== null) {
                    if (isset($seenBlocks[$parsed['id']])) {
                        $errors[$parsed['path'].'.id'][] = BlockSchema::message('distinct', 'id');
                    }

                    $seenBlocks[$parsed['id']] = true;
                }

                $variants[$variant][] = [...$parsed, 'variant' => $variant, 'position' => $index + 1];
            }
        }

        $questionSet = $kind === ContentKind::QuestionSet->value;
        $checkQuestions = array_key_exists('check_questions', $input)
            ? CheckQuestionDocument::parse($input['check_questions'], $conceptIds, $errors, self::maxQuestions($kind))
            : null;
        $slides = array_key_exists('slides', $input)
            ? SlideDocument::parse($input['slides'], array_map(fn (array $blocks): bool => $blocks !== [], $variants), $errors)
            : null;

        // Phase 5: a question set has no explanation (spec §5.2).
        if ($questionSet) {
            foreach (Variant::values() as $variant) {
                if (($input['variants'][$variant] ?? []) !== []) {
                    $errors['variants.'.$variant][] = (string) __('content.validation.question_set_no_explanation');
                }

                if (is_array($input['slides'] ?? null) && ($input['slides'][$variant] ?? []) !== []) {
                    $errors['slides.'.$variant][] = (string) __('content.validation.question_set_no_explanation');
                }
            }
        }

        [$targetPresent, $target] = self::practiceTarget($input, $kind, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new self(
            self::texts($input['title'] ?? []),
            self::texts($input['summary'] ?? []),
            self::id($input['curriculum_topic_id'] ?? null),
            self::id($input['curriculum_exercise_id'] ?? null),
            $conceptIds,
            self::int($input['page_start'] ?? null),
            self::int($input['page_end'] ?? null),
            self::int($input['estimated_minutes'] ?? null),
            $variants,
            $checkQuestions,
            $slides,
            $targetPresent,
            $target,
        );
    }

    /**
     * The most check questions a version of the kind may hold.
     */
    public static function maxQuestions(string $kind): int
    {
        return $kind === ContentKind::QuestionSet->value
            ? (int) config('vth.assessment.question_set_questions_max')
            : (int) config('vth.content.checks.max_per_version');
    }

    /**
     * Every misconception the document names, with the path of its field:
     * wrong options, wrong numbers and the practice target.
     *
     * @return list<array{id: string, path: string}>
     */
    public function misconceptionReferences(): array
    {
        $references = [];

        foreach ($this->checkQuestions ?? [] as $question) {
            foreach ($question['options'] as $option) {
                if (($option['learning_misconception_id'] ?? null) !== null) {
                    $references[] = ['id' => $option['learning_misconception_id'], 'path' => $option['path'].'.learning_misconception_id'];
                }
            }

            foreach ($question['wrong_numbers'] ?? [] as $wrong) {
                $references[] = ['id' => $wrong['learning_misconception_id'], 'path' => $wrong['path'].'.learning_misconception_id'];
            }
        }

        if ($this->practiceTarget !== null) {
            $references[] = ['id' => $this->practiceTarget, 'path' => 'practice_target.learning_misconception_id'];
        }

        return $references;
    }

    /**
     * `practice_target`: absent, null or `{learning_misconception_id}`, and
     * only on a practice set.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, list<string>>  $errors
     * @return array{0: bool, 1: string|null}
     */
    private static function practiceTarget(array $input, string $kind, array &$errors): array
    {
        if (! array_key_exists('practice_target', $input)) {
            return [false, null];
        }

        $target = $input['practice_target'];

        if ($kind !== ContentKind::Practice->value) {
            $errors['practice_target'][] = BlockSchema::message('prohibited', 'practice_target');

            return [false, null];
        }

        if ($target === null) {
            return [true, null];
        }

        if (! is_array($target) || ($target !== [] && array_is_list($target))) {
            $errors['practice_target'][] = BlockSchema::message('array', 'practice_target');

            return [false, null];
        }

        foreach (array_keys($target) as $key) {
            if ($key !== 'learning_misconception_id') {
                $errors['practice_target.'.$key][] = (string) __('content.validation.unknown_key');
            }
        }

        $id = $target['learning_misconception_id'] ?? null;

        if (! is_string($id) || ! self::isUlid($id)) {
            $errors['practice_target.learning_misconception_id'][] = BlockSchema::message($id === null ? 'required' : 'ulid', 'learning_misconception_id');

            return [false, null];
        }

        return [true, strtolower($id)];
    }

    /**
     * Every block of the document, variant by variant in the fixed order.
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(): array
    {
        return array_merge(...array_values($this->variants));
    }

    /**
     * Every pre-made slide of the document, variant by variant in the fixed
     * order (empty when the key is absent).
     *
     * @return list<array<string, mixed>>
     */
    public function slideList(): array
    {
        return $this->slides === null ? [] : array_merge(...array_values($this->slides));
    }

    /**
     * The media each block and slide references, with the kind its slot
     * needs and the field that names it: a slide's visual is a medium of the
     * slide's own type, its narration an audio.
     *
     * @return list<array{id: string, kind: MediaKind, field: string}>
     */
    public function mediaReferences(): array
    {
        $references = [];

        foreach ($this->blocks() as $block) {
            if ($block['image_media_id'] !== null) {
                $references[] = ['id' => $block['image_media_id'], 'kind' => MediaKind::Image, 'field' => $block['path'].'.image_media_id'];
            }

            foreach (['bn', 'en'] as $locale) {
                $audio = $block['translations'][$locale]['audio_media_id'] ?? null;

                if ($audio !== null) {
                    $references[] = ['id' => $audio, 'kind' => MediaKind::Audio, 'field' => $block['path'].".translations.{$locale}.audio_media_id"];
                }
            }
        }

        foreach ($this->slideList() as $slide) {
            foreach (['bn', 'en'] as $locale) {
                $texts = $slide['translations'][$locale];

                if ($texts === null) {
                    continue;
                }

                if ($texts['visual_media_id'] !== null) {
                    $references[] = [
                        'id' => $texts['visual_media_id'],
                        'kind' => $slide['type']->visualKind(),
                        'field' => $slide['path'].".translations.{$locale}.visual_media_id",
                    ];
                }

                if ($texts['audio_media_id'] !== null) {
                    $references[] = ['id' => $texts['audio_media_id'], 'kind' => MediaKind::Audio, 'field' => $slide['path'].".translations.{$locale}.audio_media_id"];
                }

                // A scene's pictures (O-16): media assets of kind image, each named once at its first use.
                foreach (SceneMedia::references($texts['scene'] ?? []) as $id => $scenePath) {
                    $references[] = ['id' => (string) $id, 'kind' => MediaKind::Image, 'field' => $slide['path'].".translations.{$locale}.scene.{$scenePath}"];
                }
            }
        }

        return $references;
    }

    /**
     * The languages the document has any text or narration in.
     *
     * @return list<string>
     */
    public function locales(): array
    {
        $locales = [];

        foreach (['bn', 'en'] as $locale) {
            $present = $this->title[$locale] !== null || $this->summary[$locale] !== null;

            foreach ([...$this->blocks(), ...($this->checkQuestions ?? []), ...$this->slideList()] as $node) {
                $present = $present || $node['translations'][$locale] !== null;
            }

            if ($present) {
                $locales[] = $locale;
            }
        }

        return $locales;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>|null
     */
    private static function block(mixed $block, string $path, array &$errors): ?array
    {
        if (! is_array($block) || array_is_list($block)) {
            $errors[$path][] = BlockSchema::message('array', 'variants');

            return null;
        }

        foreach (array_keys($block) as $key) {
            if (in_array($key, self::PROHIBITED, true)) {
                $errors[$path.'.'.$key][] = BlockSchema::message('prohibited', (string) $key);
            } elseif (! in_array($key, self::BLOCK_KEYS, true)) {
                $errors[$path.'.'.$key][] = (string) __('content.validation.unknown_key');
            }
        }

        $id = $block['id'] ?? null;

        if ($id !== null && (! is_string($id) || ! self::isUlid($id))) {
            $errors[$path.'.id'][] = BlockSchema::message('ulid', 'id');
            $id = null;
        }

        $type = is_string($block['type'] ?? null) ? BlockType::tryFrom($block['type']) : null;

        if ($type === null) {
            $errors[$path.'.type'][] = BlockSchema::message(array_key_exists('type', $block) ? 'in' : 'required', 'type');

            return null;
        }

        $settings = BlockSchema::settings($type, $block['settings'] ?? [], $path.'.settings', $errors);
        $image = $block['image_media_id'] ?? null;

        if ($type === BlockType::Image) {
            if (! is_string($image) || $image === '') {
                $errors[$path.'.image_media_id'][] = BlockSchema::message('required', 'image_media_id');
                $image = null;
            } elseif (! self::isUlid($image)) {
                $errors[$path.'.image_media_id'][] = BlockSchema::message('ulid', 'image_media_id');
                $image = null;
            } else {
                $image = strtolower($image);
            }
        } elseif ($image !== null) {
            $errors[$path.'.image_media_id'][] = BlockSchema::message('prohibited', 'image_media_id');
            $image = null;
        }

        $translations = $block['translations'] ?? null;
        $bodies = ['bn' => null, 'en' => null];

        if (! is_array($translations) || ($translations !== [] && array_is_list($translations))) {
            $errors[$path.'.translations'][] = BlockSchema::message(array_key_exists('translations', $block) ? 'array' : 'present', 'translations');
        } else {
            foreach (array_keys($translations) as $locale) {
                if (! in_array($locale, ['bn', 'en'], true)) {
                    $errors[$path.'.translations.'.$locale][] = (string) __('content.validation.unknown_key');
                }
            }

            foreach (['bn', 'en'] as $locale) {
                if (($translations[$locale] ?? null) !== null) {
                    $bodies[$locale] = BlockSchema::body($type, $settings, $translations[$locale], "{$path}.translations.{$locale}", $errors);
                }
            }
        }

        return [
            'id' => $id === null ? null : strtolower($id),
            'type' => $type,
            'settings' => $settings,
            'image_media_id' => $image,
            'translations' => $bodies,
            'path' => $path,
        ];
    }

    /**
     * @return array{bn: string|null, en: string|null}
     */
    private static function texts(mixed $texts): array
    {
        $texts = is_array($texts) ? $texts : [];

        return [
            'bn' => PlainText::cleanOrNull(is_string($texts['bn'] ?? null) ? $texts['bn'] : null),
            'en' => PlainText::cleanOrNull(is_string($texts['en'] ?? null) ? $texts['en'] : null),
        ];
    }

    private static function isUlid(string $value): bool
    {
        return preg_match('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/i', $value) === 1;
    }

    private static function id(mixed $id): ?string
    {
        return is_string($id) && $id !== '' ? strtolower($id) : null;
    }

    private static function int(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
