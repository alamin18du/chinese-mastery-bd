<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Database\Seeders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * First run on hosting without a terminal (Vercel): makes the tables, loads the content and creates the owner's account.
 * Needs APP_SECRET, and closes for good once an administrator exists.
 */
class SetupController extends Controller
{
    private const SEEDERS = [
        'access' => Seeders\AccessSeeder::class, 'settings' => Seeders\SettingsSeeder::class, 'plans' => Seeders\PlanSeeder::class,
        'hsk' => Seeders\HskContentSeeder::class, 'questions' => Seeders\QuestionBankSeeder::class, 'pages' => Seeders\SitePagesSeeder::class,
    ];

    public function page(): Response
    {
        abort_unless(config('cmbd.web_setup'), 404);
        $problem = null;
        $done = false;
        try {
            DB::connection()->getPdo();
            $done = $this->hasAdmin();
        } catch (Throwable $e) {
            report($e);
            $problem = true;
        }
        $nonce = bin2hex(random_bytes(16));

        return response()->view('setup', compact('problem', 'done', 'nonce') + ['steps' => ['tables', ...array_keys(self::SEEDERS), 'admin']])
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'")
            ->header('Cache-Control', 'no-store');
    }

    public function step(Request $r): JsonResponse
    {
        abort_unless(config('cmbd.web_setup'), 404);
        $secret = (string) config('cmbd.setup_secret');
        abort_unless(strlen($secret) >= 32 && hash_equals($secret, (string) $r->input('secret')), 403, 'APP_SECRET is not right.');
        abort_if($this->hasAdmin(), 409, 'Setup is already finished.');
        set_time_limit(290);
        ini_set('memory_limit', '512M');   // the question bank is loaded in one go

        $step = (string) $r->input('step');
        if ($step === 'tables') {
            Artisan::call('migrate', ['--force' => true]);
        } elseif (isset(self::SEEDERS[$step])) {
            Artisan::call('db:seed', ['--class' => self::SEEDERS[$step], '--force' => true]);
        } elseif ($step === 'check') {
            $this->admin($r);
        } elseif ($step === 'admin') {
            $d = $this->admin($r);
            DB::transaction(function () use ($d) {
                $user = User::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => $d['password']]);
                $user->markEmailAsVerified();
                $user->roles()->attach(Role::where('name', 'super_admin')->firstOrFail()->id);
            });
        } else {
            abort(422, 'Unknown step.');
        }

        return response()->json(['ok' => true]);
    }

    private function admin(Request $r): array
    {
        return $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:190', 'password' => ['required', 'string', Password::min(12)->letters()->numbers()]]);
    }

    private function hasAdmin(): bool
    {
        return Schema::hasTable('user_roles') && User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->exists();
    }
}
