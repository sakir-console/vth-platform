<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Enums\LoginMode;
use App\Modules\IdentityAccess\Enums\LoginResult;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Shared password authentication for browser sessions and API tokens.
 *
 * Order: parse the identifier, apply per-identifier limits, verify the
 * password, then check the account. Account status is only revealed after
 * the password has been verified; inactive accounts are reported as invalid
 * credentials like unknown identifiers.
 */
final class AuthenticateUser
{
    public function __construct(
        private readonly IdentifierNormalizer $normalizer,
        private readonly CredentialVerifier $verifier,
        private readonly LoginRateLimiter $limiter,
        private readonly RecordLoginAttempt $record,
    ) {}

    /**
     * @throws ValidationException when the identifier is malformed
     * @throws AuthenticationFailed
     */
    public function handle(
        LoginChannel $channel,
        string $identifier,
        #[\SensitiveParameter] string $password,
        ?LoginMode $mode,
        Request $request,
        ?string $deviceName = null,
    ): User {
        try {
            $normalized = $this->normalizer->parse($identifier, $mode);
        } catch (InvalidIdentifier $invalid) {
            throw ValidationException::withMessages([
                'identifier' => [__('auth.identifier.invalid_'.($invalid->type->value ?? 'any'))],
            ]);
        }

        $ip = (string) $request->ip();
        $retryAfter = $this->limiter->availableIn($channel, $normalized, $ip);

        if ($retryAfter !== null) {
            $this->record->handle($this->verifier->findUser($normalized), $channel, $normalized->type, LoginResult::Throttled, LoginFailureReason::RateLimited, $request, $deviceName);

            throw new AuthenticationFailed(LoginFailureReason::RateLimited, $retryAfter);
        }

        [$user, $passwordValid] = $this->verifier->check($normalized, $password);

        $reason = match (true) {
            ! $passwordValid || $user === null => LoginFailureReason::InvalidCredentials,
            default => $user->status->failureReason()
                ?? ($user->temporaryPasswordExpired() ? LoginFailureReason::TemporaryPasswordExpired : null),
        };

        if ($reason !== null) {
            if ($reason === LoginFailureReason::InvalidCredentials) {
                $this->limiter->recordFailure($channel, $normalized, $ip);
            }

            $this->record->handle($user, $channel, $normalized->type, LoginResult::Failed, $reason, $request, $deviceName);

            throw new AuthenticationFailed($reason);
        }

        /** @var User $user */
        $this->limiter->clear($channel, $normalized, $ip);
        $this->record->handle($user, $channel, $normalized->type, LoginResult::Succeeded, null, $request, $deviceName);

        return $user;
    }
}
