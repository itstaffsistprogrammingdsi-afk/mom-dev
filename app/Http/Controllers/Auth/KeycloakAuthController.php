<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class KeycloakAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        abort_unless($this->enabled(), 404);
        $state = Str::random(40);
        $request->session()->put('keycloak_oauth_state', $state);

        return redirect()->away($this->issuer().'/protocol/openid-connect/auth?'.http_build_query([
            'client_id' => config('services.keycloak.client_id'), 'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $state,
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->enabled(), 404);
        if (! hash_equals((string) $request->session()->pull('keycloak_oauth_state'), $request->string('state')->toString())) {
            return redirect()->route('login')->with('error', 'Sesi login Keycloak tidak valid. Silakan coba lagi.');
        }
        $token = Http::asForm()->timeout(15)->post($this->issuer().'/protocol/openid-connect/token', [
            'grant_type' => 'authorization_code', 'code' => $request->string('code'),
            'client_id' => config('services.keycloak.client_id'), 'client_secret' => config('services.keycloak.client_secret'),
            'redirect_uri' => $this->redirectUri(),
        ]);
        if ($token->failed() || ! is_string($access = $token->json('access_token'))) {
            return redirect()->route('login')->with('error', 'Keycloak menolak proses login.');
        }
        $profile = Http::withToken($access)->timeout(15)->get($this->issuer().'/protocol/openid-connect/userinfo');
        if ($profile->failed()) {
            return redirect()->route('login')->with('error', 'Profil Keycloak tidak dapat dibaca.');
        }
        $data = $profile->json();
        $email = strtolower((string) ($data['email'] ?? ''));
        if ($email === '' || (($data['email_verified'] ?? true) === false)) {
            return redirect()->route('login')->with('error', 'Keycloak tidak memberikan email terverifikasi.');
        }
        $domains = array_map('strtolower', (array) config('services.keycloak.allowed_domains', []));
        if ($domains !== [] && ! in_array(strtolower(substr(strrchr($email, '@') ?: '', 1)), $domains, true)) {
            return redirect()->route('login')->with('error', 'Domain email Anda tidak diizinkan.');
        }
        $user = User::where('keycloak_id', $data['sub'] ?? '')->orWhere('email', $email)->first();
        if ($user && ! $user->is_active) {
            return redirect()->route('login')->with('error', 'Akun Anda tidak aktif.');
        }
        if (! $user && ! config('services.keycloak.auto_provision')) {
            return redirect()->route('login')->with('error', 'Akun Keycloak Anda belum terdaftar. Hubungi administrator.');
        }
        $user ??= User::create(['name' => $data['name'] ?? $data['preferred_username'] ?? $email, 'email' => $email, 'password' => Str::random(40), 'role' => 'member', 'is_active' => true]);
        $user->forceFill(['keycloak_id' => $data['sub'], 'email_verified_at' => $user->email_verified_at ?? now(), 'last_login_at' => now()])->save();
        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function issuer(): string
    {
        return rtrim(config('services.keycloak.base_url'), '/').'/realms/'.rawurlencode(config('services.keycloak.realm'));
    }

    private function redirectUri(): string
    {
        return (string) (config('services.keycloak.redirect') ?: route('auth.keycloak.callback'));
    }

    private function enabled(): bool
    {
        return filled(config('services.keycloak.base_url')) && filled(config('services.keycloak.client_id'));
    }
}
