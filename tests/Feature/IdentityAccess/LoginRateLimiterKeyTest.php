<?php

use App\Modules\IdentityAccess\Auth\LoginRateLimiter;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;

it('never puts the phone number, email or IP into rate-limit keys', function () {
    $limiter = app(LoginRateLimiter::class);
    $phone = new NormalizedIdentifier(IdentityType::Phone, '+8801712345678');
    $email = new NormalizedIdentifier(IdentityType::Email, 'rahim@example.com');

    $keys = [
        $limiter->identifierKey($phone),
        $limiter->identifierKey($email),
        $limiter->identifierIpKey(LoginChannel::WebSession, $phone, '203.0.113.9'),
        $limiter->identifierIpKey(LoginChannel::ApiToken, $email, '203.0.113.9'),
    ];

    foreach ($keys as $key) {
        expect($key)->not->toContain('1712345678')
            ->not->toContain('rahim')
            ->not->toContain('203.0.113.9');
    }
});

it('separates channels for identifier and IP limits but shares the identifier limit', function () {
    $limiter = app(LoginRateLimiter::class);
    $phone = new NormalizedIdentifier(IdentityType::Phone, '+8801712345678');

    expect($limiter->identifierIpKey(LoginChannel::WebSession, $phone, '203.0.113.9'))
        ->not->toBe($limiter->identifierIpKey(LoginChannel::ApiToken, $phone, '203.0.113.9'));
});

it('limits an identifier after repeated failures and reports when to retry', function () {
    $limiter = app(LoginRateLimiter::class);
    $phone = new NormalizedIdentifier(IdentityType::Phone, '+8801799999999');
    $ip = '198.51.100.'.random_int(1, 254);

    foreach (range(1, LoginRateLimiter::IDENTIFIER_IP_ATTEMPTS) as $attempt) {
        expect($limiter->availableIn(LoginChannel::WebSession, $phone, $ip))->toBeNull();
        $limiter->recordFailure(LoginChannel::WebSession, $phone, $ip);
    }

    expect($limiter->availableIn(LoginChannel::WebSession, $phone, $ip))->toBeGreaterThan(0)
        ->and($limiter->availableIn(LoginChannel::ApiToken, $phone, $ip))->toBeNull();

    $limiter->clear(LoginChannel::WebSession, $phone, $ip);
    expect($limiter->availableIn(LoginChannel::WebSession, $phone, $ip))->toBeNull();
});
