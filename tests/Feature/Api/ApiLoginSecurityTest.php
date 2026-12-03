<?php

namespace Tests\Feature\Api;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Controllers\Api\AuthController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ApiLoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A user with two-factor login on. Returns the plain secret, to compute codes.
     */
    private function userWithTwoFactor(): array
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user = User::factory()->admin()->create(['email' => 'twofa@example.com', 'password' => 'secret123']);
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['recovery-code-one', 'recovery-code-two'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return [$user, $secret];
    }

    private function login(array $extra = []): TestResponse
    {
        return $this->postJson('/api/login', ['email' => 'twofa@example.com', 'password' => 'secret123'] + $extra);
    }

    #[Test]
    public function a_password_alone_is_not_enough_when_two_factor_is_on(): void
    {
        $this->userWithTwoFactor();

        $this->login()->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->login(['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    #[Test]
    public function a_valid_authenticator_code_gives_a_token(): void
    {
        [, $secret] = $this->userWithTwoFactor();

        $this->login(['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertOk()
            ->assertJsonStructure(['token', 'expires_at']);
    }

    #[Test]
    public function a_recovery_code_works_once(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->login(['code' => 'recovery-code-one'])->assertOk();
        $this->assertNotContains('recovery-code-one', $user->fresh()->recoveryCodes());

        $this->login(['code' => 'recovery-code-one'])->assertUnprocessable();
    }

    #[Test]
    public function unverified_accounts_get_no_token_and_existing_tokens_are_refused(): void
    {
        $user = User::factory()->admin()->unverified()->create(['email' => 'new@example.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'new@example.com', 'password' => 'secret123'])->assertForbidden();

        $token = $user->createToken('old')->plainTextToken;
        $this->withToken($token)->getJson('/api/products')->assertForbidden();
    }

    #[Test]
    public function login_tokens_expire_after_thirty_days(): void
    {
        User::factory()->admin()->create(['email' => 'plain@example.com', 'password' => 'secret123']);

        $token = $this->postJson('/api/login', ['email' => 'plain@example.com', 'password' => 'secret123'])->json('token');

        $this->assertEqualsWithDelta(
            now()->addDays(AuthController::LOGIN_TOKEN_DAYS)->getTimestamp(),
            PersonalAccessToken::sole()->expires_at->getTimestamp(),
            5,
        );

        $this->withToken($token)->getJson('/api/products')->assertOk();

        $this->travel(AuthController::LOGIN_TOKEN_DAYS + 1)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/products')->assertUnauthorized();
    }

    #[Test]
    public function changing_the_password_revokes_every_api_token(): void
    {
        $user = User::factory()->admin()->create(['password' => 'secret123']);
        $user->createToken('script one');
        $user->createToken('script two');

        $this->actingAs($user)->put(route('user-password.update'), [
            'current_password' => 'secret123',
            'password' => 'a-new-Password-123',
            'password_confirmation' => 'a-new-Password-123',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function resetting_the_password_revokes_every_api_token(): void
    {
        $user = User::factory()->create();
        $user->createToken('script');

        app(ResetUserPassword::class)->reset($user, ['password' => 'a-new-Password-123', 'password_confirmation' => 'a-new-Password-123']);

        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function personal_tokens_get_the_chosen_expiry_and_only_allowed_lifetimes(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->post(route('settings.tokens.store'), ['name' => 'Year token', 'access' => 'read', 'expires_in_days' => 365])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(now()->addDays(365)->getTimestamp(), $user->tokens()->sole()->expires_at->getTimestamp(), 5);

        $this->actingAs($user)->post(route('settings.tokens.store'), ['name' => 'Forever', 'access' => 'read', 'expires_in_days' => 9999])
            ->assertSessionHasErrors('expires_in_days');
    }
}
