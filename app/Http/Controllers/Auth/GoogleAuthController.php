<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthorizedUserResolver;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, AuthorizedUserResolver $users): RedirectResponse
    {
        // Google sends no code when the visitor cancels.
        if (! $request->filled('code')) {
            return $this->backToLogin('Google sign-in was cancelled.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return $this->backToLogin('That sign-in expired. Please try again.');
        }

        $user = $users->resolveFromGoogleUser($googleUser);

        if ($user === null) {
            return $this->backToLogin('This Google account is not authorized to use Prompt Refinery.');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended('/admin');
    }

    private function backToLogin(string $message): RedirectResponse
    {
        Notification::make()->title($message)->danger()->send();

        return redirect()->route('filament.admin.auth.login');
    }
}
