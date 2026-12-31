<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\SsoAccountService;
use App\Services\Auth\SsoException;
use App\Services\Auth\SsoLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'client_id' => config('services.keycloak.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
        ]));
    }

    public function callback(Request $request, SsoAccountService $accounts, SsoLoginService $login): RedirectResponse
    {
        abort_unless($this->enabled(), 404);

        $expectedState = (string) $request->session()->pull('keycloak_oauth_state');
        $state = $request->string('state')->toString();

        if ($expectedState === '' || ! hash_equals($expectedState, $state)) {
            return redirect()->route('login')->with('error', 'Sesi login Keycloak tidak valid. Silakan coba lagi.');
        }

        $token = Http::asForm()->timeout(15)->post($this->issuer().'/protocol/openid-connect/token', [
            'grant_type' => 'authorization_code',
            'code' => $request->string('code')->toString(),
            'client_id' => config('services.keycloak.client_id'),
            'client_secret' => config('services.keycloak.client_secret'),
            'redirect_uri' => $this->redirectUri(),
        ]);

        $accessToken = $token->json('access_token');

        if ($token->failed() || ! is_string($accessToken) || $accessToken === '') {
            return redirect()->route('login')->with('error', 'Keycloak menolak proses login.');
        }

        $profileResponse = Http::withToken($accessToken)->timeout(15)->get($this->issuer().'/protocol/openid-connect/userinfo');

        if ($profileResponse->failed()) {
            return redirect()->route('login')->with('error', 'Profil Keycloak tidak dapat dibaca.');
        }

        $profile = (array) $profileResponse->json();
        $email = strtolower(trim((string) ($profile['email'] ?? '')));

        if ($email === '') {
            return redirect()->route('login')->with('error', 'Keycloak tidak memberikan email terverifikasi.');
        }

        $domains = array_map('strtolower', (array) config('services.keycloak.allowed_domains', []));

        if ($domains !== [] && ! in_array(strtolower(substr(strrchr($email, '@') ?: '', 1)), $domains, true)) {
            return redirect()->route('login')->with('error', 'Domain email Anda tidak diizinkan.');
        }

        try {
            $user = $accounts->resolve('keycloak', [
                'provider_id' => $profile['sub'] ?? null,
                'email' => $email,
                'email_verified' => $profile['email_verified'] ?? null,
                'name' => $profile['name'] ?? $profile['preferred_username'] ?? $email,
                'avatar' => $profile['picture'] ?? null,
            ]);
        } catch (SsoException $exception) {
            return redirect()->route('login')->with('error', $exception->getMessage());
        }

        return $login->loginOrChallenge($request, $user);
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
