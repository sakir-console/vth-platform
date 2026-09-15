<?php

namespace App\Modules\IdentityAccess\Console;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Auth\RevokeUserAccess;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Identity\InvalidIdentifier;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Support\Audit\AuditRecorder;
use App\Support\Console\InteractiveTerminal;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates the first Global Admin from the server console. There is no public
 * endpoint for this.
 *
 * - Refuses when output is not an interactive terminal, so the temporary
 *   password is shown only on the operator's screen (never in pipes, CI logs
 *   or application logs), and only after the transaction has committed.
 * - Production needs --confirm-production and an explicit confirmation.
 * - Running it again for the same email changes nothing; it never elevates an
 *   existing account, never creates a second Global Admin and never resets
 *   a password the admin has set. --reissue-temporary-password replaces an
 *   unused temporary password only.
 */
final class BootstrapGlobalAdmin extends Command
{
    protected $signature = 'vth:platform:bootstrap-global-admin
        {--email= : Email address of the first Global Admin}
        {--name= : Display name (optional)}
        {--confirm-production : Required when APP_ENV is production}
        {--reissue-temporary-password : Replace the temporary password of the Global Admin who has never set their own password}';

    protected $description = 'Create the first Global Admin with a temporary password (server console only)';

    public function handle(
        IdentifierNormalizer $normalizer,
        InteractiveTerminal $terminal,
        ConcurrentTransaction $transaction,
        AuditRecorder $audit,
        RevokeUserAccess $revoke,
    ): int {
        $this->components->info(sprintf('Environment: %s — database: %s', $this->laravel->environment(), (string) DB::connection()->getDatabaseName()));

        if (! $terminal->isInteractive()) {
            $this->components->error('Refused: run this command in an interactive terminal. The temporary password is shown once and must not reach pipes or logs.');

            return self::FAILURE;
        }

        if ($this->laravel->isProduction() && (! $this->option('confirm-production') || ! $this->confirm('This is the production environment. Create or change the Global Admin?'))) {
            $this->components->error('Refused: production requires --confirm-production and an explicit confirmation.');

            return self::FAILURE;
        }

        $email = $this->email($normalizer);
        $name = trim((string) $this->option('name'));

        if ($email === null || mb_strlen($name) > 120) {
            $this->components->error('Enter a valid email address and a display name of at most 120 characters.');

            return self::FAILURE;
        }

        $role = Role::query()->where('key', RoleKey::GlobalAdmin->value)->where('scope', AccessScope::Platform)->first();

        if ($role === null) {
            $this->components->error('The access catalog is missing. Run the approved migrations first.');

            return self::FAILURE;
        }

        $password = Str::password(24, symbols: false);
        $expiresAt = now()->addHours((int) config('vth.platform.bootstrap_password_ttl_hours'));
        $reissue = (bool) $this->option('reissue-temporary-password');

        try {
            $outcome = $transaction->run(fn (): string => $reissue
                ? $this->reissue($role, $email, $password, $expiresAt, $audit, $revoke)
                : $this->create($role, $email, $name, $password, $expiresAt, $audit));
        } catch (UniqueConstraintViolationException) {
            $outcome = 'identifier_in_use';
        }

        return match ($outcome) {
            'created', 'reissued' => $this->showTemporaryPassword($password, $expiresAt),
            'already_bootstrapped' => $this->finish('This email already belongs to the Global Admin. Nothing was changed.', self::SUCCESS),
            'other_admin_exists' => $this->finish('Refused: a Global Admin already exists. This command only creates the first one.'),
            'identifier_in_use' => $this->finish('Refused: this email belongs to an existing account. Existing accounts are never elevated.'),
            'not_global_admin' => $this->finish('Refused: this email does not belong to the Global Admin.'),
            default => $this->finish('Refused: this Global Admin has already set their own password.'),
        };
    }

    private function email(IdentifierNormalizer $normalizer): ?NormalizedIdentifier
    {
        $input = $this->option('email') ?? $this->ask('Global Admin email address');

        try {
            return $normalizer->email((string) $input);
        } catch (InvalidIdentifier) {
            return null;
        }
    }

    private function create(Role $role, NormalizedIdentifier $email, string $name, #[\SensitiveParameter] string $password, Carbon $expiresAt, AuditRecorder $audit): string
    {
        // Serialises concurrent runs of this command.
        Role::query()->whereKey($role->id)->lockForUpdate()->first();

        $identity = $this->identity($email);
        $admins = PlatformRoleAssignment::query()->active()->where('role_id', $role->id)->pluck('user_id');

        if ($identity !== null && $admins->contains($identity->user_id)) {
            return 'already_bootstrapped';
        }

        if ($admins->isNotEmpty()) {
            return 'other_admin_exists';
        }

        if ($identity !== null) {
            return 'identifier_in_use';
        }

        $user = new User;
        $user->forceFill([
            'display_name' => $name === '' ? null : $name,
            'password' => $password,
            'locale' => 'bn',
            'status' => AccountStatus::Active,
            'must_change_password' => true,
            'password_changed_at' => null,
            'temporary_password_expires_at' => $expiresAt,
        ])->save();

        $user->identities()->create(['type' => IdentityType::Email, 'identifier' => $email->value, 'is_primary' => true, 'verified_at' => null]);

        $assignment = new PlatformRoleAssignment;
        $assignment->forceFill(['user_id' => $user->id, 'role_id' => $role->id, 'granted_by_user_id' => null, 'granted_at' => now()])->save();

        $audit->record('platform.global_admin.bootstrapped', null, 'user', $user->id, [
            'assignment_id' => $assignment->id,
            'role' => RoleKey::GlobalAdmin->value,
            'environment' => $this->laravel->environment(),
        ], actorType: 'console');

        return 'created';
    }

    private function reissue(Role $role, NormalizedIdentifier $email, #[\SensitiveParameter] string $password, Carbon $expiresAt, AuditRecorder $audit, RevokeUserAccess $revoke): string
    {
        Role::query()->whereKey($role->id)->lockForUpdate()->first();

        $identity = $this->identity($email);
        $isAdmin = $identity !== null && PlatformRoleAssignment::query()->active()->where('role_id', $role->id)->where('user_id', $identity->user_id)->exists();

        if (! $isAdmin) {
            return 'not_global_admin';
        }

        $user = User::query()->whereKey($identity->user_id)->lockForUpdate()->firstOrFail();

        if (! $user->must_change_password || $user->password_changed_at !== null) {
            return 'password_already_set';
        }

        $user->forceFill(['password' => $password, 'temporary_password_expires_at' => $expiresAt])->save();
        $revoke->all($user);

        $audit->record('platform.global_admin.temporary_password_reissued', null, 'user', $user->id, [
            'environment' => $this->laravel->environment(),
        ], actorType: 'console');

        return 'reissued';
    }

    private function identity(NormalizedIdentifier $email): ?UserIdentity
    {
        return UserIdentity::query()->where('type', IdentityType::Email)->where('identifier', $email->value)->first();
    }

    private function showTemporaryPassword(#[\SensitiveParameter] string $password, Carbon $expiresAt): int
    {
        $this->components->warn('Temporary password — shown once. Do not paste it into chat, tickets, documents, logs or Git.');
        $this->line('  '.$password);
        $this->newLine();
        $this->line('  Expires at '.$expiresAt->toIso8601String().'. Sign in at /staff/login and set a new password immediately.');

        return self::SUCCESS;
    }

    private function finish(string $message, int $code = self::FAILURE): int
    {
        $code === self::SUCCESS ? $this->components->info($message) : $this->components->error($message);

        return $code;
    }
}
