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
    protected $signature = 'user:create-admin {email} {name} {--password=}';

    protected $description = 'Create or promote an administrator account';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $password = (string) ($this->option('password') ?: Str::password(16));

        $user = DB::transaction(function () use ($email, $password): User {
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

            $user->roles()->syncWithoutDetaching(Role::query()->where('name', 'admin')->firstOrFail()->id);

            return $user;
        });

        $this->info("Administrator ready: {$user->email}");
        $this->warn('Temporary password: '.$password);

        return self::SUCCESS;
    }
}
