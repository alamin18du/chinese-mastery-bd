<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/** Runs on MySQL with the real content, because search and JSON behave differently on other databases. */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:3000');   // counts as our own website, so sessions are used
    }

    protected function staff(string $role, bool $twoFactor = true): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', $role)->first());
        if ($twoFactor) {
            $u->forceFill(['two_factor_confirmed_at' => now()])->save();
        }

        return $u->fresh();
    }
}
