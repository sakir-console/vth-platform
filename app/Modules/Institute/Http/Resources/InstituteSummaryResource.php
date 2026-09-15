<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\Institute\Models\Institute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Institute
 */
final class InstituteSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Institute $institute */
        $institute = $this->resource;

        return InstitutePresenter::summary($institute);
    }
}
