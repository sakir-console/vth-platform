<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Actions\CreatePasswordAccount;
use App\Modules\IdentityAccess\Actions\EstablishWebSession;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteApplication;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A new visitor creates an account and a draft application in one database
 * transaction. An identifier that already belongs to an account is refused
 * without attaching anything to that account or changing its password; the
 * person must sign in instead. Documents and submission are separate steps.
 */
final class RegisterApplicant
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CreatePasswordAccount $accounts,
        private readonly CreateApplicationDraft $drafts,
        private readonly EstablishWebSession $session,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @param  array<string, mixed>  $values
     * @return array{0: User, 1: InstituteApplication, 2: bool}
     */
    public function handle(Request $request, string $displayName, array $identifiers, #[\SensitiveParameter] string $password, string $locale, array $values): array
    {
        try {
            [$user, $application] = $this->transaction->run(function () use ($displayName, $identifiers, $password, $locale, $values): array {
                $user = $this->accounts->handle($displayName, $identifiers, $password, $locale);

                $this->audit->record('account.self_registered', $user, 'user', $user->id, [
                    'identity_types' => array_map(fn (NormalizedIdentifier $identifier) => $identifier->type->value, $identifiers),
                ]);

                return [$user, $this->drafts->create($user, $values)];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['identifier' => [__('institutes.registration.identifier_unavailable')]]);
        }

        $sessionStarted = $request->hasSession();

        if ($sessionStarted) {
            $this->session->handle($request, $user);
        }

        return [$user, $application, $sessionStarted];
    }
}
