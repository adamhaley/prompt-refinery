<?php

namespace App\Console\Commands;

use App\Models\AuthorizedEmail;
use Illuminate\Console\Command;

class AllowEmailCommand extends Command
{
    protected $signature = 'admin:allow
        {email : The Google account email}
        {--revoke : Take access away instead}';

    protected $description = 'Let a Google account sign in to the admin, or take its access away';

    public function handle(): int
    {
        $email = AuthorizedEmail::normalize((string) $this->argument('email'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("{$email} is not an email address.");

            return self::FAILURE;
        }

        $allowed = ! $this->option('revoke');
        AuthorizedEmail::query()->updateOrCreate(['email' => $email], ['is_active' => $allowed]);
        $this->info($allowed ? "{$email} can sign in." : "{$email} can no longer use the admin.");

        return self::SUCCESS;
    }
}
