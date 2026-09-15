<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use Illuminate\Cache\RateLimiter;
use RuntimeException;

/**
 * Per-identifier sign-in limits (the per-IP limits are route throttles).
 *
 * - identifier + IP, per channel: 5 failures per 15 minutes
 * - identifier across channels: 20 failures per 60 minutes
 *
 * Keys contain an HMAC of the normalised identifier, never the phone number
 * or email itself. Only the cache holds these counters; unknown identifiers
 * never create database records. Rotating APP_KEY only resets the counters.
 */
final class LoginRateLimiter
{
    public const IDENTIFIER_IP_ATTEMPTS = 5;

    public const IDENTIFIER_IP_DECAY = 15 * 60;

    public const IDENTIFIER_ATTEMPTS = 20;

    public const IDENTIFIER_DECAY = 60 * 60;

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * Seconds until another attempt is allowed, or null when not limited.
     */
    public function availableIn(LoginChannel $channel, NormalizedIdentifier $identifier, string $ip): ?int
    {
        $blocked = [];

        if ($this->limiter->tooManyAttempts($this->identifierIpKey($channel, $identifier, $ip), self::IDENTIFIER_IP_ATTEMPTS)) {
            $blocked[] = $this->limiter->availableIn($this->identifierIpKey($channel, $identifier, $ip));
        }

        if ($this->limiter->tooManyAttempts($this->identifierKey($identifier), self::IDENTIFIER_ATTEMPTS)) {
            $blocked[] = $this->limiter->availableIn($this->identifierKey($identifier));
        }

        return $blocked === [] ? null : max(1, ...$blocked);
    }

    public function recordFailure(LoginChannel $channel, NormalizedIdentifier $identifier, string $ip): void
    {
        $this->limiter->hit($this->identifierIpKey($channel, $identifier, $ip), self::IDENTIFIER_IP_DECAY);
        $this->limiter->hit($this->identifierKey($identifier), self::IDENTIFIER_DECAY);
    }

    public function clear(LoginChannel $channel, NormalizedIdentifier $identifier, string $ip): void
    {
        $this->limiter->clear($this->identifierIpKey($channel, $identifier, $ip));
    }

    public function identifierIpKey(LoginChannel $channel, NormalizedIdentifier $identifier, string $ip): string
    {
        return 'vth:login:'.$channel->value.':'.$this->digest($identifier).':'.hash('sha256', $ip);
    }

    public function identifierKey(NormalizedIdentifier $identifier): string
    {
        return 'vth:login:identifier:'.$this->digest($identifier);
    }

    private function digest(NormalizedIdentifier $identifier): string
    {
        return hash_hmac('sha256', $identifier->type->value.'|'.$identifier->value, self::secret());
    }

    private static function secret(): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException('APP_KEY must be set before sign-in rate limiting can be used.');
        }

        $material = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;

        return hash_hkdf('sha256', $material, 32, 'vth-login-limiter');
    }
}
