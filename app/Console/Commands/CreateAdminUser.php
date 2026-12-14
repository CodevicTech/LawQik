<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateAdminUser extends Command
{
    protected $signature = 'user:create-admin {email} {name} {--password=} {--reset-password : Replace the password for an existing account}';

    protected $description = 'Create or promote an administrator account';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $password = (string) ($this->option('password') ?: Str::password(16));
        $resetPassword = (bool) $this->option('reset-password');

        $user = DB::transaction(function () use ($email, $password, $resetPassword): User {
            $user = User::query()->firstOrCreate(
                ['email' => $email],
                [
                    'name' => (string) $this->argument('name'),
                    'account_type' => 'staff',
                    'password' => $password,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            if ($resetPassword && ! $user->wasRecentlyCreated) {
                $user->update(['password' => $password]);
            }

            $user->roles()->syncWithoutDetaching(Role::query()->where('name', 'admin')->firstOrFail()->id);

            return $user;
        });

        $this->info("Administrator ready: {$user->email}");

        if ($user->wasRecentlyCreated || $resetPassword) {
            $this->warn('Temporary password: '.$password);
        } else {
            $this->info('Existing password retained. Use --reset-password to replace it.');
        }

        return self::SUCCESS;
    }
}
