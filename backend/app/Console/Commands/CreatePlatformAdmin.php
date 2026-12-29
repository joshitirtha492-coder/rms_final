<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PasswordPolicy;
use App\Services\RehabProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Creates a platform owner account. The password is typed hidden (or read from RMS_ADMIN_PASSWORD) and never printed. */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:create-admin {--name=} {--email=}';
    protected $description = 'Create a platform administrator (the website owner)';

    public function handle(): int
    {
        RehabProvisioner::syncPermissionCatalogue();
        $name = $this->option('name') ?: $this->ask('Full name');
        $email = strtolower($this->option('email') ?: $this->ask('Email'));
        $password = getenv('RMS_ADMIN_PASSWORD') ?: $this->secret('Password (9+ chars, upper, lower, number, symbol)');

        $v = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', PasswordPolicy::rule()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }
        User::query()->create(['name' => $name, 'email' => $email, 'password' => $password, 'is_platform_admin' => true]);
        $this->info("Platform admin {$email} created. Two-factor setup will be required at first sign-in.");

        return self::SUCCESS;
    }
}
