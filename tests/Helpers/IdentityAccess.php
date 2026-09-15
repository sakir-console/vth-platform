<?php

/*
| Shared helpers for database-backed IdentityAccess tests. Each test file that
| uses them opts in to RefreshDatabase itself; the database guard refuses to
| run those traits outside vth_platform_test.
*/

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use Database\Factories\UserFactory;

if (! function_exists('browserHeaders')) {
    /**
     * Headers that make Sanctum treat the request as coming from the first-party
     * SPA (a stateful domain), so it gets a session.
     *
     * @return array<string, string>
     */
    function browserHeaders(): array
    {
        return ['Referer' => 'http://localhost/login', 'Origin' => 'http://localhost', 'Accept' => 'application/json'];
    }
}

if (! function_exists('accountWith')) {
    /**
     * @param  array<string, mixed>  $state
     */
    function accountWith(IdentityType $type = IdentityType::Phone, string $identifier = '01712345678', array $state = []): User
    {
        return UserFactory::new()->state($state)->withIdentity($type, $identifier)->create();
    }
}

if (! function_exists('signInPayload')) {
    /**
     * @return array<string, string|null>
     */
    function signInPayload(string $identifier = '01712345678', ?string $password = null, ?string $mode = 'phone'): array
    {
        return ['identifier' => $identifier, 'password' => $password ?? UserFactory::PASSWORD, 'login_mode' => $mode];
    }
}
