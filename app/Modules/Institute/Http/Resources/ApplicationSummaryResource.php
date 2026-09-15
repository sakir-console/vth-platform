<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\Institute\Models\InstituteApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InstituteApplication
 */
final class ApplicationSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InstituteApplication $application */
        $application = $this->resource;
        $summary = ApplicationPresenter::summary($application);

        if ($application->relationLoaded('applicant')) {
            $summary['applicant'] = ['id' => $application->applicant->id, 'display_name' => $application->applicant->display_name];
        }

        return $summary;
    }
}
