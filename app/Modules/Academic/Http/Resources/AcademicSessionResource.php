<?php

namespace App\Modules\Academic\Http\Resources;

use App\Modules\Academic\Models\AcademicSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AcademicSession
 */
final class AcademicSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AcademicSession $session */
        $session = $this->resource;

        return AcademicPresenter::sessionSummary($session);
    }
}
