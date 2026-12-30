<?php

namespace Tests\Feature\Console\Commands;

use App\Models\AuthorizedEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllowEmailCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_allows_revokes_and_allows_again(): void
    {
        $this->artisan('admin:allow', ['email' => 'Owner@Example.com'])->assertSuccessful();
        $this->assertTrue(AuthorizedEmail::allows('owner@example.com'));

        $this->artisan('admin:allow', ['email' => 'owner@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse(AuthorizedEmail::allows('owner@example.com'));

        $this->artisan('admin:allow', ['email' => 'owner@example.com'])->assertSuccessful();
        $this->assertTrue(AuthorizedEmail::allows('owner@example.com'));
    }

    public function test_it_rejects_something_that_is_not_an_email(): void
    {
        $this->artisan('admin:allow', ['email' => 'owner'])->assertFailed();

        $this->assertSame(0, AuthorizedEmail::count());
    }
}
