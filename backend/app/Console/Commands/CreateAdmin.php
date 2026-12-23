<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'cmbd:create-admin {email} {--name=Administrator} {--role=super_admin}';

    protected $description = 'Create an administrator, or give an existing account an admin role';

    public function handle(): int
    {
        $role = Role::where('name', $this->option('role'))->firstOrFail();
        $email = strtolower($this->argument('email'));
        $user = User::where('email', $email)->first();
        if (! $user) {
            $password = (string) $this->secret('Password');
            $v = Validator::make(['email' => $email, 'password' => $password], ['email' => 'required|email', 'password' => ['required', Password::min(12)->letters()->numbers()]]);
            if ($v->fails()) {
                $this->error($v->errors()->first());

                return self::FAILURE;
            }
            $user = User::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
            $user->markEmailAsVerified();
        }
        $user->roles()->syncWithoutDetaching([$role->id]);
        $this->info("$email is now {$role->label}. Sign in and turn on two-step sign-in to open the admin area.");

        return self::SUCCESS;
    }
}
