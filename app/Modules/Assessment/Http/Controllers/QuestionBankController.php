<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\QuestionBankRequest;
use App\Modules\Assessment\Http\Resources\BankQuestionPresenter;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\Assessment\Support\TeachingScope;
use Illuminate\Http\JsonResponse;

/**
 * The teacher's question bank (T4, spec §5.6, D-203, D-227): the questions
 * of the question sets placed under the class subject's current curriculum
 * version, filtered and paginated, with their answer keys and links (staff
 * data), `used_in_ended_checks`, and the filter choices. No child data, not
 * audited.
 */
final class QuestionBankController extends Controller
{
    /**
     * T4: GET …/my-classes/{instructorAssignment}/question-bank.
     */
    public function index(QuestionBankRequest $request, TeachingScope $scope, QuestionBank $bank): JsonResponse
    {
        $assignment = $scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $locale = app()->getLocale();
        $page = $request->page();
        $perPage = $request->perPage();
        $result = $bank->page($assignment, $request->filters(), $page, $perPage);
        $concepts = $result['concepts'];
        $data = $concepts === null ? [] : array_map(
            fn (array $row): array => BankQuestionPresenter::present($row, $concepts, null, $result['used'][$row['lineage_id']] ?? 0, $locale),
            $result['rows'],
        );
        $total = $result['total'];
        $from = $total === 0 || $data === [] ? null : ($page - 1) * $perPage + 1;

        return PrivateJson::page($data, [
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'total' => $total,
            'from' => $from,
            'to' => $from === null ? null : $from + count($data) - 1,
        ], [
            'curriculum_available' => $result['curriculum_available'],
            'filters' => [
                'topics' => $concepts === null ? [] : array_map(fn (array $topic): array => (array) BankQuestionPresenter::topic($topic, $concepts, $locale), $result['filters']['topics']),
                'concepts' => $concepts === null ? [] : array_values(array_filter(array_map(fn (string $id): ?array => $concepts->ref($id, $locale), $result['filters']['concept_ids']))),
                'misconceptions' => $concepts === null ? [] : array_values(array_filter(array_map(fn (string $id): ?array => $concepts->staffMisconception($id, $locale), $result['filters']['misconception_ids']))),
            ],
        ]);
    }
}
