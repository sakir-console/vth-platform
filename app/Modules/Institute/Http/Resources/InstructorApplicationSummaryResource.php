<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List entry. Reviewer lists load the applicant and receive masked contact
 * details; applicant lists never include the applicant block.
 *
 * @mixin InstructorApplication
 */
final class InstructorApplicationSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InstructorApplication $application */
        $application = $this->resource;

        return $application->relationLoaded('applicant')
            ? InstructorApplicationPresenter::reviewerSummary($application)
            : InstructorApplicationPresenter::summary($application);
    }
}
