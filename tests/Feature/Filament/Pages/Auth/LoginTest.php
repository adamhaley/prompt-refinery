<?php

namespace Tests\Feature\Filament\Pages\Auth;

use App\Filament\Pages\Auth\Login;
use App\Models\AuthorizedEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_refuses_a_correct_password(): void
    {
        $this->app['env'] = 'production';
        $user = User::factory()->create(['password' => 'password']);
        AuthorizedEmail::create(['email' => $user->email]);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_production_shows_only_the_google_button(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertDontSee('type="password"', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function passwordEnvironments(): array
    {
        return ['local' => ['local'], 'agent preview' => ['preview']];
    }

    #[DataProvider('passwordEnvironments')]
    public function test_passwords_work_where_google_is_not_registered(string $environment): void
    {
        $this->app['env'] = $environment;
        $user = User::factory()->create(['password' => 'password']);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }
}
