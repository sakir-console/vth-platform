<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Actions\CreatePasswordAccount;
use App\Modules\IdentityAccess\Actions\EstablishWebSession;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstructorApplication;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A new visitor creates their own account and an instructor application in
 * one transaction. An identifier that already belongs to an account is
 * refused without attaching anything to that account or changing its
 * password; the person signs in and applies from there. The account holds no
 * institute access until an Institute Admin approves.
 */
final class RegisterInstructorApplicant
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CreatePasswordAccount $accounts,
        private readonly CreateInstructorApplication $applications,
        private readonly EstablishWebSession $session,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @param  array{designation: ?string, applicant_message: ?string}  $values
     * @return array{0: User, 1: InstructorApplication, 2: bool}
     */
    public function handle(Request $request, string $displayName, array $identifiers, #[\SensitiveParameter] string $password, string $locale, string $instituteId, array $values): array
    {
        try {
            [$user, $application] = $this->transaction->run(function () use ($displayName, $identifiers, $password, $locale, $instituteId, $values): array {
                $user = $this->accounts->handle($displayName, $identifiers, $password, $locale);

                $this->audit->record('account.self_registered', $user, 'user', $user->id, [
                    'identity_types' => array_map(fn (NormalizedIdentifier $identifier) => $identifier->type->value, $identifiers),
                ]);

                return [$user, $this->applications->create($user, $instituteId, $values)];
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'user_identities')) {
                throw ValidationException::withMessages(['identifier' => [__('institutes.registration.identifier_unavailable')]]);
            }

            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }

        $sessionStarted = $request->hasSession();

        if ($sessionStarted) {
            $this->session->handle($request, $user);
        }

        return [$user, $application, $sessionStarted];
    }
}
