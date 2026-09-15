<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List entry. Reviewer lists load the applicant and receive masked contact
 * details; guardian lists never include the applicant block.
 *
 * @mixin StudentApplication
 */
final class StudentApplicationSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var StudentApplication $application */
        $application = $this->resource;

        return $application->relationLoaded('applicant')
            ? StudentGuardianPresenter::reviewerSummary($application)
            : StudentGuardianPresenter::applicationSummary($application);
    }
}
