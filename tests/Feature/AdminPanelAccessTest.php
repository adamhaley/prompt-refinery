<?php

namespace Tests\Feature;

use App\Models\AuthorizedEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_user_can_open_the_admin_panel_outside_local(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertOk();
    }

    public function test_production_admits_only_allowed_emails_and_ends_revoked_sessions(): void
    {
        $this->app['env'] = 'production';
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin')->assertForbidden();

        $allowed = AuthorizedEmail::create(['email' => $user->email]);
        $this->get('/admin')->assertOk();

        $allowed->update(['is_active' => false]);
        $this->get('/admin')->assertForbidden();
    }
}
