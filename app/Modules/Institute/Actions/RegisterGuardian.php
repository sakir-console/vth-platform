<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Actions\CreatePasswordAccount;
use App\Modules\IdentityAccess\Actions\EstablishWebSession;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A new visitor creates a guardian account (own password, unverified
 * identifiers) and receives the Guardian role, which opens only their own
 * dashboard. An identifier that already belongs to an account is refused
 * without attaching anything to that account or changing its password.
 */
final class RegisterGuardian
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CreatePasswordAccount $accounts,
        private readonly AssignAccountRole $roles,
        private readonly EstablishWebSession $session,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @return array{0: User, 1: bool}
     */
    public function handle(Request $request, string $displayName, array $identifiers, #[\SensitiveParameter] string $password, string $locale): array
    {
        try {
            $user = $this->transaction->run(function () use ($displayName, $identifiers, $password, $locale): User {
                $user = $this->accounts->handle($displayName, $identifiers, $password, $locale);

                $this->audit->record('account.self_registered', $user, 'user', $user->id, [
                    'identity_types' => array_map(fn (NormalizedIdentifier $identifier) => $identifier->type->value, $identifiers),
                ]);
                $this->roles->handle($user, RoleKey::Guardian, null);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['identifier' => [__('institutes.registration.identifier_unavailable')]]);
        }

        $sessionStarted = $request->hasSession();

        if ($sessionStarted) {
            $this->session->handle($request, $user);
        }

        return [$user, $sessionStarted];
    }
}
