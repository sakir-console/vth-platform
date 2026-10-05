<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Learning\Support\ConceptMaterial;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The printable practice sheet of a misconception (T3, spec §5.6, C10): the
 * misconception must be in the class subject's current catalogue and have
 * practice material under the current version (ConceptMaterial::practice),
 * else 404. The practice set's questions in authored order, each with its
 * key, and the staff texts plus the learner title. No child data.
 */
final class PracticeSheetQuery
{
    public function __construct(
        private readonly TeachingScope $scope,
        private readonly ConceptMaterial $material,
    ) {}

    /**
     * @return array{misconception: array<string, mixed>, content: array{content_id: string, title: string, lang: string}, questions: list<array<string, mixed>>}
     */
    public function for(InstructorAssignment $assignment, string $misconceptionId, string $locale): array
    {
        $misconceptionId = strtolower($misconceptionId);
        ['curriculum' => $curriculum, 'version' => $version, 'concepts' => $concepts] = $this->scope->curriculum($assignment);

        if ($curriculum === null || $version === null || $concepts === null || ! $concepts->hasMisconception($misconceptionId)) {
            throw new NotFoundHttpException;
        }

        $material = $this->material->practice($curriculum->id, $version->id, $misconceptionId) ?? throw new NotFoundHttpException;
        $rows = array_values(QuestionBank::load([], [$material['content_version_id']]));
        $titles = DB::table('content_version_translations')->where('content_version_id', $material['content_version_id'])->pluck('title', 'locale');
        $title = ['bn' => $titles['bn'] ?? null, 'en' => $titles['en'] ?? null];
        $english = $locale === 'en' && $title['en'] !== null && array_filter($rows, fn (array $row): bool => QuestionBank::lang($row, 'en') !== 'en') === [];
        $lang = $english ? 'en' : 'bn';

        return [
            'misconception' => (array) $concepts->staffMisconception($misconceptionId, $locale),
            'content' => ['content_id' => $material['content_id'], 'title' => LocaleResolver::pick($title, $lang) ?? '', 'lang' => $lang],
            'questions' => array_map(fn (array $row): array => PrintableAssessment::item($row, (int) $row['position'], (string) $row['id'], true, $locale), $rows),
        ];
    }
}
