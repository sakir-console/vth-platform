<?php

namespace App\Modules\Learning\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Every learner read at `/institutes/{institute}/learning…` (spec §4.2):
 * the student's own `institute.learning.use` at the path institute (403
 * auth.forbidden, or 403 institute.feature_disabled while `learning` is
 * paused), before any lookup. The scope checks follow in the controller.
 */
class LearnerReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $this->context()->authorize(PermissionKey::InstituteLearningUse);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function context(): CurrentInstitute
    {
        return app(CurrentInstitute::class);
    }

    public function student(): User
    {
        /** @var User */
        return $this->user();
    }

    public function instituteId(): string
    {
        return $this->context()->institute->id;
    }
}
