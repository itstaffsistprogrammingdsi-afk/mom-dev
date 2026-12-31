<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SsoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_callback_requires_explicit_verified_email_claim(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);
        $this->configureGoogle([
            'id' => 'google-1',
            'email' => 'user@example.com',
            'name' => 'User',
        ]);

        $this->withSession(['google_oauth_state' => 'state'])
            ->get(route('auth.google.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_keycloak_callback_requires_explicit_verified_email_claim(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);
        $this->configureKeycloak([
            'sub' => 'keycloak-1',
            'email' => 'user@example.com',
            'name' => 'User',
        ]);

        $this->withSession(['keycloak_oauth_state' => 'state'])
            ->get(route('auth.keycloak.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertNull($user->fresh()->keycloak_id);
    }

    public function test_google_callback_links_verified_email_to_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);
        $this->configureGoogle([
            'id' => 'google-1',
            'email' => 'user@example.com',
            'name' => 'User',
            'verified_email' => true,
            'picture' => 'https://example.test/avatar.png',
        ]);

        $this->withSession(['google_oauth_state' => 'state'])
            ->get(route('auth.google.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame('google-1', $user->fresh()->google_id);
        $this->assertSame('https://example.test/avatar.png', $user->fresh()->avatar);
    }

    public function test_keycloak_callback_links_verified_email_to_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);
        $this->configureKeycloak([
            'sub' => 'keycloak-1',
            'email' => 'user@example.com',
            'name' => 'User',
            'email_verified' => true,
        ]);

        $this->withSession(['keycloak_oauth_state' => 'state'])
            ->get(route('auth.keycloak.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame('keycloak-1', $user->fresh()->keycloak_id);
    }

    public function test_google_callback_does_not_link_unverified_local_account(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'user@example.com']);
        $this->configureGoogle([
            'id' => 'google-1',
            'email' => 'user@example.com',
            'name' => 'User',
            'verified_email' => true,
        ]);

        $this->withSession(['google_oauth_state' => 'state'])
            ->get(route('auth.google.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_keycloak_callback_does_not_link_unverified_local_account(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'user@example.com']);
        $this->configureKeycloak([
            'sub' => 'keycloak-1',
            'email' => 'user@example.com',
            'name' => 'User',
            'email_verified' => true,
        ]);

        $this->withSession(['keycloak_oauth_state' => 'state'])
            ->get(route('auth.keycloak.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertNull($user->fresh()->keycloak_id);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_google_callback_requires_local_two_factor_challenge(): void
    {
        $user = $this->userWithTwoFactor(['email' => 'user@example.com']);
        $this->configureGoogle([
            'id' => 'google-1',
            'email' => 'user@example.com',
            'name' => 'User',
            'verified_email' => true,
        ]);

        $this->withSession(['google_oauth_state' => 'state'])
            ->get(route('auth.google.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHas('two_factor_user_id', $user->id);

        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), [
            'code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_keycloak_callback_requires_local_two_factor_challenge(): void
    {
        $user = $this->userWithTwoFactor(['email' => 'user@example.com']);
        $this->configureKeycloak([
            'sub' => 'keycloak-1',
            'email' => 'user@example.com',
            'name' => 'User',
            'email_verified' => true,
        ]);

        $this->withSession(['keycloak_oauth_state' => 'state'])
            ->get(route('auth.keycloak.callback', ['state' => 'state', 'code' => 'code']))
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHas('two_factor_user_id', $user->id);

        $this->assertGuest();

        $this->post(route('two-factor.challenge.store'), [
            'code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
    }

    private function configureGoogle(array $profile): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
            'services.google.auto_provision' => false,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token']),
            'https://www.googleapis.com/oauth2/v2/userinfo' => Http::response($profile),
        ]);
    }

    private function configureKeycloak(array $profile): void
    {
        config([
            'services.keycloak.base_url' => 'https://keycloak.example.test',
            'services.keycloak.realm' => 'test',
            'services.keycloak.client_id' => 'keycloak-client',
            'services.keycloak.client_secret' => 'keycloak-secret',
            'services.keycloak.redirect' => 'http://localhost/auth/keycloak/callback',
            'services.keycloak.auto_provision' => false,
        ]);

        Http::fake([
            'https://keycloak.example.test/realms/test/protocol/openid-connect/token' => Http::response(['access_token' => 'keycloak-token']),
            'https://keycloak.example.test/realms/test/protocol/openid-connect/userinfo' => Http::response($profile),
        ]);
    }

    private function userWithTwoFactor(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill([
            'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
            'two_factor_recovery_codes' => ['recovery-one'],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }
}
