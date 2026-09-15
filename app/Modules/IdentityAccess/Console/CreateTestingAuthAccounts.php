<?php

namespace App\Modules\IdentityAccess\Console;

use App\Modules\IdentityAccess\Auth\LoginRateLimiter;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Support\Database\DestructiveDatabaseGuard;
use Illuminate\Cache\RateLimiter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creates or resets the deterministic accounts used by browser tests.
 *
 * Refuses to run unless APP_ENV is exactly "testing" and the resolved
 * database name ends in "_test". Prints no password, hash, token or
 * connection detail.
 */
final class CreateTestingAuthAccounts extends Command
{
    protected $signature = 'vth:testing:auth-accounts';

    protected $description = 'Create or reset test-only sign-in accounts in the _test database (testing environment only)';

    public function handle(IdentifierNormalizer $normalizer, RateLimiter $rateLimiter, LoginRateLimiter $loginLimiter): int
    {
        $guard = DestructiveDatabaseGuard::forApplication($this->laravel);

        if ($this->laravel->environment() !== 'testing' || ! $guard->permits() || $guard->resolvedDatabaseName() === 'vth_platform') {
            $this->components->error('Refused: test accounts can only be created when APP_ENV=testing and the database name ends in "_test".');

            return self::FAILURE;
        }

        /** @var array{password: string, accounts: list<array{key: string, display_name: ?string, status: string, must_change_password?: bool, temporary_password_expired?: bool, platform_roles?: list<string>, identities: list<array{type: string, value: string}>}>} $fixture */
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/auth-test-accounts.json')), true, flags: JSON_THROW_ON_ERROR);
        $passwordHash = Hash::make($fixture['password']);
        $rows = [];

        DB::transaction(function () use ($fixture, $normalizer, $passwordHash, $rateLimiter, $loginLimiter, &$rows): void {
            foreach ($fixture['accounts'] as $account) {
                $identifiers = array_map(
                    fn (array $identity): NormalizedIdentifier => $normalizer->parse($identity['value'], null)->type === IdentityType::from($identity['type'])
                        ? $normalizer->parse($identity['value'], null)
                        : throw new \UnexpectedValueException("Fixture identity for {$account['key']} has the wrong type."),
                    $account['identities'],
                );

                $existing = UserIdentity::query()
                    ->whereIn('identifier', array_map(fn (NormalizedIdentifier $identifier) => $identifier->value, $identifiers))
                    ->first();

                $user = $existing !== null ? User::query()->findOrFail($existing->user_id) : new User;

                $user->forceFill([
                    'display_name' => $account['display_name'],
                    'password' => $passwordHash,
                    'locale' => 'bn',
                    'status' => AccountStatus::from($account['status']),
                    'must_change_password' => $account['must_change_password'] ?? false,
                    'temporary_password_expires_at' => ($account['temporary_password_expired'] ?? false) ? now()->subDay() : null,
                    'password_changed_at' => now(),
                    'last_login_at' => null,
                ])->save();

                foreach ($account['platform_roles'] ?? [] as $roleKey) {
                    $roleId = Role::query()->where('key', $roleKey)->where('scope', AccessScope::Platform)->value('id')
                        ?? throw new \UnexpectedValueException("Fixture platform role {$roleKey} is not in the catalog.");

                    if (! PlatformRoleAssignment::query()->active()->where('user_id', $user->getKey())->where('role_id', $roleId)->exists()) {
                        (new PlatformRoleAssignment)->forceFill(['user_id' => $user->getKey(), 'role_id' => $roleId, 'granted_at' => now()])->save();
                    }
                }

                $user->tokens()->delete();
                $user->loginHistories()->delete();
                DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();

                foreach ($identifiers as $index => $identifier) {
                    UserIdentity::query()
                        ->firstOrNew(['type' => $identifier->type, 'identifier' => $identifier->value])
                        ->forceFill([
                            'user_id' => $user->getKey(),
                            'is_primary' => $index === 0 || $identifier->type !== $identifiers[0]->type,
                            'verified_at' => null,
                        ])
                        ->save();

                    $rateLimiter->clear($loginLimiter->identifierKey($identifier));

                    foreach (LoginChannel::cases() as $channel) {
                        foreach (['127.0.0.1', '::1'] as $ip) {
                            $rateLimiter->clear($loginLimiter->identifierIpKey($channel, $identifier, $ip));
                        }
                    }

                    $rows[] = [$account['key'], $identifier->type->value, $identifier->value, $account['status']];
                }
            }
        });

        $this->components->info(count($fixture['accounts']).' test-only accounts are ready in the test database.');
        $this->table(['Account', 'Identity type', 'Identifier', 'Status'], $rows);

        return self::SUCCESS;
    }
}
