<?php

require_once __DIR__.'/../../Helpers/IdentityAccess.php';

use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Enums\LoginResult;
use App\Modules\IdentityAccess\Models\LoginHistory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records successes and failures for existing accounts without any credential', function () {
    $user = accountWith();

    $this->postJson('/api/v1/auth/tokens', [...signInPayload('01712345678', 'secret wrong phrase'), 'device_name' => 'Phone'], ['User-Agent' => str_repeat('A', 400)]);
    $token = $this->postJson('/api/v1/auth/tokens', [...signInPayload(), 'device_name' => 'Phone'])->json('data.token');

    $rows = LoginHistory::query()->orderBy('occurred_at')->orderBy('id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->user_id)->toBe($user->id)
        ->and($rows[0]->channel)->toBe(LoginChannel::ApiToken)
        ->and($rows[0]->result)->toBe(LoginResult::Failed)
        ->and($rows[0]->failure_reason)->toBe(LoginFailureReason::InvalidCredentials)
        ->and(strlen((string) $rows[0]->user_agent))->toBeLessThanOrEqual(255)
        ->and($rows[1]->result)->toBe(LoginResult::Succeeded)
        ->and($rows[1]->device_name)->toBe('Phone');

    $dump = LoginHistory::query()->get()->toJson();

    expect($dump)->not->toContain('secret wrong phrase')
        ->not->toContain(UserFactory::PASSWORD)
        ->not->toContain(explode('|', $token)[1])
        ->not->toContain('1712345678');
});

it('does not record attempts for unknown identifiers', function () {
    $this->postJson('/api/v1/auth/tokens', [...signInPayload('01312345678'), 'device_name' => 'Phone'])->assertStatus(422);

    expect(LoginHistory::query()->count())->toBe(0);
});

it('prunes history older than 180 days', function () {
    $user = accountWith();
    $old = LoginHistory::query()->create(['user_id' => $user->id, 'channel' => LoginChannel::WebSession, 'result' => LoginResult::Succeeded, 'occurred_at' => now()->subDays(181)]);
    $recent = LoginHistory::query()->create(['user_id' => $user->id, 'channel' => LoginChannel::WebSession, 'result' => LoginResult::Succeeded, 'occurred_at' => now()->subDays(10)]);

    $this->artisan('model:prune', ['--model' => [LoginHistory::class]])->assertSuccessful();

    expect(LoginHistory::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(LoginHistory::query()->whereKey($recent->id)->exists())->toBeTrue();
});

it('keeps history when an account is deleted', function () {
    $user = accountWith();
    $row = LoginHistory::query()->create(['user_id' => $user->id, 'channel' => LoginChannel::WebSession, 'result' => LoginResult::Succeeded, 'occurred_at' => now()]);

    $user->delete();

    expect($row->fresh()->user_id)->toBeNull();
});
