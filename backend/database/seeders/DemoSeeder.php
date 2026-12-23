<?php

namespace Database\Seeders;

use App\Models\Level;
use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Accounts for development and browser tests only: php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo accounts must not exist in production.');
        }
        foreach (['student' => null, 'editor' => 'content_editor', 'admin' => 'super_admin'] as $name => $role) {
            $u = User::firstOrCreate(['email' => "$name@demo.test"], ['name' => 'Demo '.ucfirst($name), 'password' => 'demo-pass-123', 'locale' => 'bn']);
            $u->markEmailAsVerified();
            UserProfile::where('user_id', $u->id)->update(['current_level_id' => Level::where('number', 1)->value('id'), 'country' => 'BD']);
            if ($role) {
                $u->roles()->syncWithoutDetaching([Role::where('name', $role)->value('id')]);
            }
        }
    }
}
