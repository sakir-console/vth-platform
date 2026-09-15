<?php

namespace Database\Factories;

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /** Plain password used by every factory account in tests. */
    public const PASSWORD = 'correct horse battery';

    protected static ?string $passwordHash = null;

    public function definition(): array
    {
        return [
            'display_name' => fake()->name(),
            'password' => static::$passwordHash ??= Hash::make(self::PASSWORD),
            'locale' => 'bn',
            'status' => AccountStatus::Active,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ];
    }

    public function status(AccountStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function withoutPassword(): static
    {
        return $this->state(['password' => null, 'password_changed_at' => null]);
    }

    public function mustChangePassword(?DateTimeInterface $expiresAt = null): static
    {
        return $this->state(['must_change_password' => true, 'temporary_password_expires_at' => $expiresAt]);
    }

    public function withIdentity(IdentityType $type, string $input, bool $primary = true): static
    {
        return $this->afterCreating(function (User $user) use ($type, $input, $primary) {
            $normalizer = new IdentifierNormalizer;
            $identifier = match ($type) {
                IdentityType::Phone => $normalizer->phone($input),
                IdentityType::Email => $normalizer->email($input),
                IdentityType::Username => $normalizer->username($input),
            };

            $user->identities()->create([
                'type' => $identifier->type,
                'identifier' => $identifier->value,
                'is_primary' => $primary,
            ]);
        });
    }
}
