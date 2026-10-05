<?php

namespace App\Modules\Learning\Support;

use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumOutline;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The concepts of one published curriculum version as learner pages need
 * them (spec Â§6.8, Â§6.10, Â§9.1 ConceptRef): the concept order, each
 * concept's reference in the curriculum's own resolved language, its
 * prerequisites in version order and the topic that introduces it. Built
 * from one CurriculumOutline load; a published version is immutable, so a
 * request may reuse it freely.
 */
final class VersionConcepts
{
    /** @var array<string, array<string, mixed>> */
    private array $concepts = [];

    /** @var array<string, list<string>> */
    private array $prerequisites = [];

    /** @var array<string, array{id: string, lineage_id: string, title: array{bn: string|null, en: string|null}, introduces: list<string>, links: list<string>}> */
    private array $topics = [];

    /** @var array<string, string> concept id => introducing topic id */
    private array $introducedBy = [];

    /** @var array<string, string> */
    private array $locales = [];

    /** @var array<string, array<string, mixed>> the catalogue by registry id, in position order */
    private array $misconceptions = [];

    /**
     * @param  array<string, mixed>  $outline  a CurriculumOutline
     */
    public function __construct(public readonly string $versionId, public readonly string $curriculumId, private readonly array $outline)
    {
        $ids = [];

        foreach ($outline['concepts'] as $concept) {
            $this->concepts[(string) $concept['learning_concept_id']] = $concept;
            $ids[(string) $concept['key']] = (string) $concept['learning_concept_id'];
        }

        foreach ($outline['prerequisites'] as $edge) {
            $concept = $ids[$edge['concept']] ?? null;
            $requires = $ids[$edge['requires']] ?? null;

            if ($concept !== null && $requires !== null) {
                $this->prerequisites[$concept][] = $requires;
            }
        }

        foreach ($this->prerequisites as $concept => $required) {
            usort($required, fn (string $a, string $b): int => [$this->position($a), $a] <=> [$this->position($b), $b]);
            $this->prerequisites[$concept] = array_values(array_unique($required));
        }

        foreach ($outline['chapters'] as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                $introduces = [];
                $links = [];

                foreach ($topic['concepts'] as $link) {
                    $id = $ids[$link['key']] ?? null;

                    if ($id === null) {
                        continue;
                    }

                    $links[] = $id;

                    if ($link['relation'] === 'introduces') {
                        $introduces[] = $id;
                        $this->introducedBy[$id] ??= (string) $topic['id'];
                    }
                }

                $this->topics[(string) $topic['id']] = [
                    'id' => (string) $topic['id'],
                    'lineage_id' => (string) $topic['lineage_id'],
                    'title' => $topic['title'],
                    'introduces' => $introduces,
                    'links' => $links,
                ];
            }
        }

        foreach ($outline['misconceptions'] ?? [] as $misconception) {
            $this->misconceptions[(string) $misconception['learning_misconception_id']] = $misconception;
        }
    }

    public static function load(string $versionId): self
    {
        $version = CurriculumVersion::query()->find($versionId) ?? throw new NotFoundHttpException;

        return new self($version->id, $version->curriculum_id, CurriculumOutline::load($version));
    }

    /**
     * The curriculum's resolved language for a requested locale (D-137).
     */
    public function locale(string $requested): string
    {
        return $this->locales[$requested] ??= LocaleResolver::curriculum($this->outline, $requested)['locale'];
    }

    /**
     * @return list<string> the concept ids in version order
     */
    public function ids(): array
    {
        return array_keys($this->concepts);
    }

    public function has(string $conceptId): bool
    {
        return isset($this->concepts[$conceptId]);
    }

    public function position(string $conceptId): int
    {
        return (int) ($this->concepts[$conceptId]['position'] ?? PHP_INT_MAX);
    }

    /**
     * Sorts concept ids by version position, then id; unknown ids last.
     *
     * @param  iterable<string>  $conceptIds
     * @return list<string>
     */
    public function sort(iterable $conceptIds): array
    {
        $ids = array_values(array_unique(is_array($conceptIds) ? $conceptIds : iterator_to_array($conceptIds, false)));
        usort($ids, fn (string $a, string $b): int => [$this->position($a), $a] <=> [$this->position($b), $b]);

        return $ids;
    }

    /**
     * A ConceptRef (Â§9.1), or null for a concept outside this version.
     *
     * @return array{learning_concept_id: string, key: string, name: string, lang: string, role: string, level_number: int|null}|null
     */
    public function ref(string $conceptId, string $requested): ?array
    {
        $concept = $this->concepts[$conceptId] ?? null;

        if ($concept === null) {
            return null;
        }

        $locale = $this->locale($requested);

        return [
            'learning_concept_id' => $conceptId,
            'key' => (string) $concept['key'],
            'name' => LocaleResolver::pick($concept['name'], $locale) ?? '',
            'lang' => $locale,
            'role' => (string) $concept['role'],
            'level_number' => $concept['level_number'] === null ? null : (int) $concept['level_number'],
        ];
    }

    /**
     * A ConceptName (Â§9.1), or null for a concept outside this version.
     *
     * @return array{name: string, lang: string}|null
     */
    public function name(string $conceptId, string $requested): ?array
    {
        $ref = $this->ref($conceptId, $requested);

        return $ref === null ? null : ['name' => $ref['name'], 'lang' => $ref['lang']];
    }

    /**
     * The prerequisites of a concept in this version, by version position
     * then id.
     *
     * @return list<string>
     */
    public function prerequisites(string $conceptId): array
    {
        return $this->prerequisites[$conceptId] ?? [];
    }

    /**
     * The prerequisite graph of the version (concept => its prerequisites).
     *
     * @return array<string, list<string>>
     */
    public function graph(): array
    {
        return $this->prerequisites;
    }

    /**
     * The topic of this version that introduces the concept, with every
     * concept it introduces, or null.
     *
     * @return array{id: string, lineage_id: string, title: array{bn: string|null, en: string|null}, introduces: list<string>, links: list<string>}|null
     */
    public function introducingTopic(string $conceptId): ?array
    {
        $topicId = $this->introducedBy[$conceptId] ?? null;

        return $topicId === null ? null : $this->topics[$topicId];
    }

    /**
     * A topic of this version by lineage, or null.
     *
     * @return array{id: string, lineage_id: string, title: array{bn: string|null, en: string|null}, introduces: list<string>, links: list<string>}|null
     */
    public function topicByLineage(string $lineageId): ?array
    {
        foreach ($this->topics as $topic) {
            if ($topic['lineage_id'] === $lineageId) {
                return $topic;
            }
        }

        return null;
    }

    /*
    | Misconception catalogue (Phase 5, spec §5.4). Every view and offer names
    | a misconception from the catalogue of one version (normally the class
    | subject's current version); a registry id missing from it is ignored.
    */

    /**
     * @return list<string> the catalogued registry ids in position order
     */
    public function misconceptionIds(): array
    {
        return array_keys($this->misconceptions);
    }

    public function hasMisconception(string $misconceptionId): bool
    {
        return isset($this->misconceptions[$misconceptionId]);
    }

    public function misconceptionPosition(string $misconceptionId): int
    {
        return (int) ($this->misconceptions[$misconceptionId]['position'] ?? PHP_INT_MAX);
    }

    /**
     * The concept a catalogued misconception sits under, or null.
     */
    public function misconceptionConcept(string $misconceptionId): ?string
    {
        $entry = $this->misconceptions[$misconceptionId] ?? null;

        return $entry === null ? null : (string) $entry['learning_concept_id'];
    }

    /**
     * A LearnerMisconception (§8.3): the reviewed learner title only, in the
     * curriculum's resolved language (D-228), or null outside the catalogue.
     *
     * @return array{learning_misconception_id: string, learner_title: string, lang: string}|null
     */
    public function learnerMisconception(string $misconceptionId, string $requested): ?array
    {
        $entry = $this->misconceptions[$misconceptionId] ?? null;

        if ($entry === null) {
            return null;
        }

        $locale = $this->locale($requested);

        return [
            'learning_misconception_id' => $misconceptionId,
            'learner_title' => LocaleResolver::pick($entry['learner_title'], $locale) ?? '',
            'lang' => $locale,
        ];
    }

    /**
     * A guardian's returning mistake (§8.2): the learner title and the home
     * tip only (D-228), or null outside the catalogue.
     *
     * @return array{learner_title: string, guardian_tip: string, lang: string}|null
     */
    public function guardianMisconception(string $misconceptionId, string $requested): ?array
    {
        $entry = $this->misconceptions[$misconceptionId] ?? null;

        if ($entry === null) {
            return null;
        }

        $locale = $this->locale($requested);

        return [
            'learner_title' => LocaleResolver::pick($entry['learner_title'], $locale) ?? '',
            'guardian_tip' => LocaleResolver::pick($entry['guardian_tip'], $locale) ?? '',
            'lang' => $locale,
        ];
    }

    /**
     * A StaffMisconceptionRef (§8.1): staff texts and the learner title, for
     * teachers only; never sent to a child or a guardian (D-228).
     *
     * @return array{learning_misconception_id: string, key: string, title: string, teacher_tip: string|null, learner_title: string, lang: string, learning_concept_id: string}|null
     */
    public function staffMisconception(string $misconceptionId, string $requested): ?array
    {
        $entry = $this->misconceptions[$misconceptionId] ?? null;

        if ($entry === null) {
            return null;
        }

        $locale = $this->locale($requested);

        return [
            'learning_misconception_id' => $misconceptionId,
            'key' => (string) $entry['key'],
            'title' => LocaleResolver::pick($entry['title'], $locale) ?? '',
            'teacher_tip' => LocaleResolver::pick($entry['teacher_tip'], $locale),
            'learner_title' => LocaleResolver::pick($entry['learner_title'], $locale) ?? '',
            'lang' => $locale,
            'learning_concept_id' => (string) $entry['learning_concept_id'],
        ];
    }
}
