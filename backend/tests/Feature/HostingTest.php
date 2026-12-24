<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What only Vercel hosting uses: the first-run page, housekeeping over HTTP and refusing files that would be lost. */
class HostingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'a-long-test-secret-of-more-than-32-characters';

    private function step(string $step, array $extra = [])
    {
        return $this->postJson('/api/v1/setup', $extra + ['step' => $step, 'secret' => self::SECRET, 'name' => 'Owner', 'email' => 'Owner@example.com', 'password' => 'correct horse 42']);
    }

    public function test_first_run_is_closed_on_ordinary_servers(): void
    {
        config(['cmbd.web_setup' => false, 'cmbd.setup_secret' => self::SECRET]);
        $this->get('/api/v1/setup')->assertNotFound();
        $this->step('access')->assertNotFound();
        $this->getJson('/api/v1/upkeep')->assertNotFound();
    }

    public function test_first_run_needs_the_secret_and_closes_once_there_is_an_administrator(): void
    {
        config(['cmbd.web_setup' => true, 'cmbd.setup_secret' => null]);
        $this->step('access', ['secret' => ''])->assertForbidden();
        config(['cmbd.setup_secret' => 'short']);
        $this->step('access', ['secret' => 'short'])->assertForbidden();
        config(['cmbd.setup_secret' => self::SECRET]);
        $this->step('access', ['secret' => str_repeat('x', 40)])->assertForbidden();
        $this->get('/api/v1/setup')->assertOk()->assertSee('APP_SECRET')->assertDontSee(self::SECRET);

        $this->step('check', ['password' => 'short'])->assertUnprocessable();
        $this->step('tables')->assertOk();
        $this->step('access')->assertOk();
        $this->step('access')->assertOk();
        $this->step('admin')->assertOk();

        $u = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($u->hasVerifiedEmail());
        $this->assertSame(['super_admin'], $u->roles->pluck('name')->all());
        $this->step('admin', ['email' => 'second@example.com'])->assertConflict();
        $this->assertDatabaseCount('user_roles', 1);
        $this->get('/api/v1/setup')->assertOk()->assertDontSee('<form', false);
    }

    public function test_upkeep_checks_its_secret_or_runs_at_most_once_an_hour(): void
    {
        config(['cmbd.web_setup' => true, 'cmbd.cron_secret' => 'cron-secret']);
        $this->getJson('/api/v1/upkeep')->assertForbidden();
        $this->getJson('/api/v1/upkeep', ['Authorization' => 'Bearer cron-secret'])->assertOk()->assertJson(['ran' => true]);
        config(['cmbd.cron_secret' => null]);
        $this->getJson('/api/v1/upkeep')->assertOk()->assertJson(['ran' => true]);
        $this->getJson('/api/v1/upkeep')->assertOk()->assertJson(['ran' => false]);
    }

    public function test_uploads_are_refused_without_lasting_storage(): void
    {
        config(['cmbd.file_uploads' => false]);
        $this->actingAs(User::factory()->create())->postJson('/api/v1/me/recordings', [])->assertStatus(503);
    }
}
