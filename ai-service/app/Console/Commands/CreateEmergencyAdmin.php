<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates (or resets) the single emergency back office account, for when
 * RightAlly single sign-on is unavailable. Two-factor login is required on
 * first sign-in.
 */
class CreateEmergencyAdmin extends Command
{
    protected $signature = 'assistant:emergency-admin {email}';

    protected $description = 'Create or reset the emergency back office account';

    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give a valid email address.');

            return self::FAILURE;
        }

        User::query()->where('is_emergency', true)->where('email', '!=', $email)->update(['is_emergency' => false]);

        $password = Str::password(24);
        User::query()->updateOrCreate(['email' => $email], [
            'name' => 'Emergency admin',
            'password' => $password,
            'role' => 'admin',
            'admin_level' => 'super',
            'is_emergency' => true,
        ]);

        $this->warn('Emergency account ready. This password is shown once; store it in your password manager:');
        $this->line($password);
        $this->line('An authenticator app must be set up at first sign-in.');

        return self::SUCCESS;
    }
}
