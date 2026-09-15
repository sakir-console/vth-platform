<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\ApplicationFields;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;

/**
 * Creates a draft for an existing account. The applicant's row is locked so
 * the open-application limit holds under concurrent requests.
 */
final class CreateApplicationDraft
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordApplicationTransition $history,
    ) {}

    /**
     * @param  array<string, mixed>  $values  normalised institute fields
     */
    public function handle(User $applicant, array $values): InstituteApplication
    {
        return $this->transaction->run(fn () => $this->create($applicant, $values));
    }

    /**
     * For use inside an open transaction.
     *
     * @param  array<string, mixed>  $values
     */
    public function create(User $applicant, array $values): InstituteApplication
    {
        User::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();

        $max = (int) config('vth.institutes.max_open_applications');
        $open = InstituteApplication::query()
            ->where('applicant_user_id', $applicant->id)
            ->whereIn('status', ApplicationStatus::open())
            ->count();

        if ($open >= $max) {
            throw new RefusedRequest(ApiErrorCode::ApplicationLimitReached, 422, ['max_open_applications' => $max]);
        }

        $application = new InstituteApplication;
        $application->forceFill([
            'applicant_user_id' => $applicant->id,
            'status' => ApplicationStatus::Draft,
            'submission_count' => 0,
            'version' => 1,
        ]);
        ApplicationFields::apply($application, $values);
        $application->save();

        $this->history->handle($application, null, $applicant, ApplicationActorRole::Applicant, 'institute_application.created');

        return $application;
    }
}
