<?php

namespace App\Services;

use App\Models\AuthorizedEmail;
use App\Models\User;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class AuthorizedUserResolver
{
    /**
     * The user for a Google account on the allow-list, created on their first sign-in.
     */
    public function resolveFromGoogleUser(SocialiteUser $googleUser): ?User
    {
        $email = AuthorizedEmail::normalize((string) $googleUser->getEmail());

        if (! AuthorizedEmail::allows($email)) {
            return null;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->fill([
            'name' => $googleUser->getName() ?: $email,
            'avatar' => $googleUser->getAvatar(),
        ]);
        $user->email_verified_at ??= now();
        $user->save();

        return $user;
    }
}
