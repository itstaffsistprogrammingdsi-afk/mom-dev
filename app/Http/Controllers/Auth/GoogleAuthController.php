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

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');

        abort_if(blank($clientId) || blank($clientSecret), 404);

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'prompt' => 'select_account',
            'state' => $state,
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request, SsoAccountService $accounts, SsoLoginService $login): RedirectResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');

        abort_if(blank($clientId) || blank($clientSecret), 404);

        $expectedState = $request->session()->pull('google_oauth_state');
        $state = $request->string('state')->toString();

        if (! $expectedState || ! hash_equals($expectedState, $state)) {
            return redirect()->route('login')->with('error', 'Sesi login Google tidak valid. Silakan coba lagi.');
        }

        $code = $request->string('code')->toString();

        if ($code === '') {
            return redirect()->route('login')->with('error', 'Login Google dibatalkan.');
        }

        $tokenResponse = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if ($tokenResponse->failed()) {
            return redirect()->route('login')->with('error', 'Google menolak proses login. Silakan coba lagi.');
        }

        $accessToken = $tokenResponse->json('access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            return redirect()->route('login')->with('error', 'Token Google tidak valid.');
        }

        $profileResponse = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/oauth2/v2/userinfo');

        if ($profileResponse->failed()) {
            return redirect()->route('login')->with('error', 'Profil Google tidak dapat dibaca.');
        }

        $profile = (array) $profileResponse->json();
        $email = strtolower(trim((string) ($profile['email'] ?? '')));

        if ($email === '') {
            return redirect()->route('login')->with('error', 'Akun Google tidak memiliki email.');
        }

        $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        $allowedDomains = array_map('strtolower', (array) config('services.google.allowed_domains', []));

        if ($allowedDomains !== [] && ! in_array($domain, $allowedDomains, true)) {
            return redirect()->route('login')->with('error', 'Domain email Anda tidak diizinkan untuk masuk.');
        }

        try {
            $user = $accounts->resolve('google', [
                'provider_id' => $profile['id'] ?? null,
                'email' => $email,
                'email_verified' => $profile['verified_email'] ?? null,
                'name' => $profile['name'] ?? $email,
                'avatar' => $profile['picture'] ?? null,
            ]);
        } catch (SsoException $exception) {
            return redirect()->route('login')->with('error', $exception->getMessage());
        }

        return $login->loginOrChallenge($request, $user);
    }

    private function redirectUri(): string
    {
        return (string) (config('services.google.redirect') ?: route('auth.google.callback'));
    }
}
