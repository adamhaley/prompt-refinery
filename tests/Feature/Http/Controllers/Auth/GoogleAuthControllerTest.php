<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Models\AuthorizedEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleAuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_visitors_to_google_with_a_callback_on_the_current_host(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);

        $this->get('https://refinery.ahmedia.ai/auth/google')
            ->assertRedirectContains('redirect_uri='.urlencode('https://refinery.ahmedia.ai/auth/google/callback'));
    }

    public function test_an_allowed_google_account_is_signed_in_and_created(): void
    {
        AuthorizedEmail::create(['email' => 'Owner@Example.com']);
        $this->googleReturns('owner@example.COM');

        $this->get('/auth/google/callback?code=abc')->assertRedirect('/admin');

        $this->assertAuthenticatedAs(User::where('email', 'owner@example.com')->sole());
    }

    public function test_an_existing_user_is_reused(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        AuthorizedEmail::create(['email' => $user->email]);
        $this->googleReturns($user->email);

        $this->get('/auth/google/callback?code=abc');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_an_unlisted_google_account_is_turned_away(): void
    {
        $this->googleReturns('stranger@example.com');

        $this->get('/auth/google/callback?code=abc')->assertRedirect('/admin/login');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_a_deactivated_email_is_turned_away(): void
    {
        AuthorizedEmail::create(['email' => 'former@example.com', 'is_active' => false]);
        $this->googleReturns('former@example.com');

        $this->get('/auth/google/callback?code=abc')->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_cancelling_at_google_returns_to_the_login_page(): void
    {
        $this->get('/auth/google/callback?error=access_denied')->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_an_expired_sign_in_returns_to_the_login_page(): void
    {
        $this->get('/auth/google/callback?code=abc&state=stale')->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    private function googleReturns(string $email): void
    {
        Socialite::shouldReceive('driver->user')->andReturn(
            (new GoogleUser)->map(['id' => '1', 'name' => 'Owner', 'email' => $email, 'avatar' => 'https://example.com/a.png'])
        );
    }
}
