<?php

namespace App\Modules\Learning\Support;

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Learning\Models\LearningRun;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pinned content version of one run as the learner writers and
 * presenters need it (spec §6.2, §6.3): its stored document
 * (ContentSnapshot, read once), its status, the language it is delivered
 * in (D-137), its non-empty variants and the run's question pool: the
 * version's questions that have a concept link (T3), restricted to the
 * run's focus concept when it has one. Plain reads; published versions are
 * immutable, only the status can change (a withdrawal).
 */
final class RunContent
{
    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function __construct(
        public readonly ContentVersion $version,
        public readonly array $snapshot,
        public readonly string $locale,
        private readonly ?string $focusConceptId,
    ) {}

    public static function load(LearningRun $run, string $requestedLocale): self
    {
        $version = ContentVersion::query()->with('content')->find($run->content_version_id) ?? throw new NotFoundHttpException;
        $snapshot = ContentSnapshot::load($version);

        return new self($version, $snapshot, LearnerDelivery::locale($version, $snapshot, $requestedLocale), $run->focus_learning_concept_id);
    }

    public function withdrawn(): bool
    {
        return $this->version->status === ContentVersionStatus::Withdrawn;
    }

    public function status(): string
    {
        return $this->version->status->value;
    }

    public function contentKind(): string
    {
        return $this->version->content->kind->value;
    }

    public function title(): string
    {
        return (string) ($this->snapshot['title'][$this->locale] ?? '');
    }

    /**
     * The non-empty variants of the version, in the fixed order.
     *
     * @return list<string>
     */
    public function available(): array
    {
        return ContentSnapshot::nonEmptyVariants($this->snapshot);
    }

    /**
     * The run's question pool, by position.
     *
     * @return list<array<string, mixed>> CheckQuestionSnapshot entries
     */
    public function pool(): array
    {
        return array_values(array_filter(
            $this->snapshot['check_questions'] ?? [],
            fn (array $question): bool => $question['learning_concept_id'] !== null
                && ($this->focusConceptId === null || $question['learning_concept_id'] === $this->focusConceptId),
        ));
    }

    public function hasQuestions(): bool
    {
        return $this->pool() !== [];
    }

    /**
     * One stored question of the version by id.
     *
     * @return array<string, mixed>|null
     */
    public function question(string $questionId): ?array
    {
        foreach ($this->snapshot['check_questions'] ?? [] as $question) {
            if ($question['id'] === $questionId) {
                return $question;
            }
        }

        return null;
    }

    /**
     * The block lineages of one variant.
     *
     * @return list<string>
     */
    public function blockLineages(string $variant): array
    {
        return array_map(fn (array $block): string => (string) $block['lineage_id'], $this->snapshot['variants'][$variant] ?? []);
    }

    /**
     * The grading facts of a question (GameGrader's $question).
     *
     * @param  array<string, mixed>  $question
     * @return array{options: list<array{id: string, position: int, is_correct: bool}>, number_answer: int|null, items: list<array{id: string, position: int}>}
     */
    public static function graderQuestion(array $question): array
    {
        return [
            'options' => array_map(fn (array $option): array => ['id' => $option['id'], 'position' => $option['position'], 'is_correct' => $option['is_correct']], $question['options']),
            'number_answer' => $question['number_answer'],
            'items' => array_map(fn (array $item): array => ['id' => $item['id'], 'position' => $item['position']], $question['items']),
        ];
    }

    /**
     * A text of a question, option or item in a language, or null.
     *
     * @param  array<string, mixed>  $entry  an entry with `translations`
     */
    public static function text(array $entry, string $locale, string $key): ?string
    {
        $value = $entry['translations'][$locale][$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
