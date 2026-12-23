<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordLink;
use App\Notifications\VerifyEmailLink;
use App\Services\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private array $form = ['name' => 'রহিম', 'email' => 'Rahim@Example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'level' => 1, 'country' => 'BD', 'accept_terms' => true];

    public function test_register_verify_and_sign_in(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', $this->form)->assertCreated()->assertJsonPath('user.verified', false)->assertJsonPath('user.profile.level', 1)->assertJsonPath('user.profile.currency', 'BDT');
        $u = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->getJson('/api/v1/me/dashboard')->assertForbidden();

        Notification::assertSentTo($u, VerifyEmailLink::class, function ($n) use ($u, &$link) {
            parse_str(parse_url($n->url($u), PHP_URL_QUERY), $q);
            $link = $q['link'];

            return true;
        });
        $this->getJson($link.'x')->assertForbidden();
        $this->getJson($link)->assertOk();
        $this->assertTrue($u->fresh()->hasVerifiedEmail());
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'rahim@example.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'rahim@example.com', 'password' => 'secret123'])->assertOk()->assertJsonPath('user.plan.code', 'free');
        $this->getJson('/api/v1/me/dashboard')->assertOk();
        $this->assertStringStartsWith('$2y$', $u->fresh()->password);
    }

    public function test_weak_passwords_and_taken_emails_are_refused(): void
    {
        $this->postJson('/api/v1/auth/register', ['password' => 'short', 'password_confirmation' => 'short'] + $this->form)->assertJsonValidationErrors('password');
        User::factory()->create(['email' => 'rahim@example.com']);
        $this->postJson('/api/v1/auth/register', $this->form)->assertJsonValidationErrors('email');
    }

    public function test_password_reset(): void
    {
        Notification::fake();
        $u = User::factory()->create();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $u->email])->assertOk();
        Notification::assertSentTo($u, ResetPasswordLink::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $d = ['token' => $token, 'email' => $u->email, 'password' => 'brandnew1', 'password_confirmation' => 'brandnew1'];
        $this->postJson('/api/v1/auth/reset-password', $d)->assertOk();
        $this->postJson('/api/v1/auth/reset-password', $d)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'brandnew1'])->assertOk();
    }

    public function test_two_step_sign_in(): void
    {
        $u = User::factory()->create();
        $t = new Totp;
        $secret = $this->actingAs($u)->postJson('/api/v1/auth/two-factor/setup', ['password' => 'password'])->assertOk()->json('secret');
        $codes = $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => $t->code($secret, intdiv(time(), 30))])->assertOk()->json('recovery_codes');
        $this->assertStringNotContainsString($secret, DB::table('users')->where('id', $u->id)->value('two_factor_secret'));
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'password'])->assertOk()->assertExactJson(['two_factor' => true]);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user', null);
        $this->postJson('/api/v1/auth/two-factor', ['code' => '000000'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/two-factor', ['code' => $codes[0]])->assertOk()->assertJsonPath('user.id', $u->id);
        $this->assertCount(7, $u->fresh()->two_factor_recovery_codes);
    }

    public function test_changing_the_password_keeps_this_session(): void
    {
        $u = User::factory()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'password'])->assertOk();
        $this->postJson('/api/v1/auth/password', ['current_password' => 'nope', 'password' => 'another123', 'password_confirmation' => 'another123'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/password', ['current_password' => 'password', 'password' => 'another123', 'password_confirmation' => 'another123'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.id', $u->id);
    }

    public function test_account_deletion_erases_personal_data(): void
    {
        $u = User::factory()->create(['email' => 'gone@example.com']);
        $this->actingAs($u)->postJson('/api/v1/flashcards', ['level' => 1, 'count' => 5])->assertCreated();
        $this->deleteJson('/api/v1/auth/account', ['password' => 'password'])->assertOk();
        $this->assertDatabaseMissing('users', ['email' => 'gone@example.com']);
        $this->assertDatabaseMissing('flashcards', ['user_id' => $u->id]);
        $this->assertSame('deleted', $u->fresh()->status);
    }

    public function test_sign_in_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertTooManyRequests();
    }

    public function test_suspended_accounts_are_locked_out(): void
    {
        $u = User::factory()->create();
        $u->forceFill(['status' => 'suspended'])->save();
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'password'])->assertForbidden();
        $this->actingAs($u)->getJson('/api/v1/me/dashboard')->assertForbidden();
    }
}
