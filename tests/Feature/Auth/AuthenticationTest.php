<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_login_screen_exposes_apk_download_when_configured(): void
    {
        config(['mobile.apk_url' => 'https://downloads.example.com/mom.apk']);

        $this->get('/login')
            ->assertInertia(fn (Assert $page) => $page
                ->where('apkDownloadUrl', 'https://downloads.example.com/mom.apk')
            );
    }

    public function test_login_screen_hides_apk_download_when_unavailable(): void
    {
        config([
            'mobile.apk_url' => null,
            'mobile.apk_path' => null,
            'mobile.apk_directory' => storage_path('framework/testing/missing-apk-'.uniqid()),
        ]);

        $this->get('/login')
            ->assertInertia(fn (Assert $page) => $page
                ->where('apkDownloadUrl', null)
            );
    }

    public function test_apk_download_serves_latest_file(): void
    {
        $directory = storage_path('framework/testing/apk-'.uniqid());
        mkdir($directory, 0777, true);
        file_put_contents($directory.'/mom.apk', 'apk-content');

        config([
            'mobile.apk_url' => null,
            'mobile.apk_path' => null,
            'mobile.apk_directory' => $directory,
        ]);

        try {
            $this->get(route('mobile.apk'))
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.android.package-archive');
        } finally {
            unlink($directory.'/mom.apk');
            rmdir($directory);
        }
    }

    public function test_google_login_is_unavailable_without_credentials(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get(route('auth.google.redirect'))->assertNotFound();
    }

    public function test_google_login_redirects_to_google_when_configured(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost:8000/auth/google/callback',
        ]);

        $this->get(route('auth.google.redirect'))
            ->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth')
            ->assertRedirectContains('client_id=test-client-id');
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.login',
        ]);
    }

    public function test_inactive_users_can_not_authenticate()
    {
        $user = User::factory()->create(['is_active' => false]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    public function test_inactive_authenticated_users_are_logged_out()
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_login_records_last_login_timestamp()
    {
        $user = User::factory()->create(['last_login_at' => null]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.logout',
        ]);
    }
}
