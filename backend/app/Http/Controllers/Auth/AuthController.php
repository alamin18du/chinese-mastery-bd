<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Level;
use App\Models\User;
use App\Services\Audit;
use App\Services\Entitlements;
use App\Services\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private Totp $totp) {}

    public function register(Request $request): JsonResponse
    {
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:users',
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
            'locale' => ['nullable', Rule::in(config('cmbd.locales'))],
            'level' => 'nullable|integer|between:1,9',
            'country' => 'nullable|string|size:2',
            'timezone' => 'nullable|timezone:all',
            'referral' => 'nullable|string|max:12',
            'accept_terms' => 'accepted',
        ]);
        $user = DB::transaction(function () use ($d) {
            $u = User::create([
                'name' => $d['name'], 'email' => Str::lower($d['email']), 'password' => $d['password'], 'locale' => $d['locale'] ?? 'en',
                'referred_by' => isset($d['referral']) ? User::where('referral_code', Str::upper($d['referral']))->value('id') : null,
            ]);
            $country = Str::upper($d['country'] ?? 'BD');
            $u->profile->update([
                'country' => $country, 'currency' => $country === 'BD' ? 'BDT' : 'USD', 'timezone' => $d['timezone'] ?? 'Asia/Dhaka',
                'current_level_id' => Level::where('status', 'published')->where('number', $d['level'] ?? 1)->value('id'),
            ]);

            return $u;
        });
        rescue(fn () => $user->sendEmailVerificationNotification());   // a mail problem must not undo the sign-up
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $this->present($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'remember' => 'boolean']);
        $user = User::where('email', Str::lower($d['email']))->first();
        // Checked against a dummy hash too, so timing does not reveal which emails have accounts.
        $ok = Hash::check($d['password'], $user?->password ?? '$2y$12$3dWnGCP8xPpZVY1hcEZl3uX9zVFFkvnyOXXvJHnrJ5R3nMEr5mFyi');
        if (! $user || ! $ok) {
            throw ValidationException::withMessages(['email' => 'The email or password is not right.']);
        }
        abort_if($user->status !== 'active', 403, 'This account is not active.');

        if ($user->hasTwoFactor()) {
            $request->session()->put('two_factor', ['id' => $user->id, 'remember' => $d['remember'] ?? false, 'until' => now()->addMinutes(5)->timestamp]);

            return response()->json(['two_factor' => true]);
        }

        return $this->signIn($request, $user, $d['remember'] ?? false);
    }

    public function twoFactorChallenge(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => 'required|string|max:20']);
        $pending = $request->session()->get('two_factor');
        abort_if(! $pending || $pending['until'] < time(), 422, 'Sign in again.');
        $user = User::findOrFail($pending['id']);
        if (! $this->acceptCode($user, $d['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right.']);
        }
        $request->session()->forget('two_factor');

        return $this->signIn($request, $user, $pending['remember']);
    }

    private function acceptCode(User $user, string $code): bool
    {
        $code = trim($code);
        if (preg_match('/^\d{6}$/', $code)) {
            $step = $this->totp->verify($user->two_factor_secret, $code, $user->two_factor_last_step);
            if ($step !== null) {
                $user->forceFill(['two_factor_last_step' => $step])->save();
            }

            return $step !== null;
        }
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $hash) {
            if (Hash::check(Str::lower($code), $hash)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    private function signIn(Request $request, User $user, bool $remember): JsonResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        if ($user->hasPermission('admin.access')) {
            Audit::log('auth.admin_login', $user);
        }

        return response()->json(['user' => $this->present($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user() ? $this->present($request->user()) : null]);
    }

    private function present(User $u): array
    {
        $u->loadMissing('profile.currentLevel', 'roles.permissions');
        $e = app(Entitlements::class);
        $s = $e->current($u);

        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'verified' => $u->hasVerifiedEmail(), 'locale' => $u->locale,
            'referral_code' => $u->referral_code, 'two_factor' => $u->hasTwoFactor(),
            'roles' => $u->roles->pluck('name'), 'permissions' => $u->permissionNames(), 'rank' => $e->rank($u),
            'plan' => $s ? ['code' => $s->plan->code, 'name' => $s->plan->name, 'status' => $s->status, 'ends_at' => $s->ends_at] : ['code' => 'free', 'name' => 'Free'],
            'profile' => [
                'level' => $u->profile->currentLevel?->number, 'country' => $u->profile->country, 'timezone' => $u->profile->timezone, 'currency' => $u->profile->currency,
                'daily_goal' => $u->profile->daily_goal, 'new_cards_per_day' => $u->profile->new_cards_per_day, 'bio' => $u->profile->bio,
            ],
        ];
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink(['email' => Str::lower($request->input('email')), 'status' => 'active']);

        // The same answer whether or not the account exists.
        return response()->json(['ok' => true]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $d = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $status = Password::reset($d, function (User $u, string $password) {
            $u->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            Audit::log('auth.password_reset', $u, [], $u->id);
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This link is no longer valid. Ask for a new one.']);
        }

        return response()->json(['ok' => true]);
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        abort_unless($request->hasValidSignature(absolute: false), 403, 'This link is no longer valid.');
        $user = User::findOrFail($id);
        abort_unless(hash_equals(sha1($user->email), $hash), 403, 'This link is no longer valid.');
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json(['ok' => true]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['ok' => true]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $d = $request->validate([
            'name' => 'sometimes|string|max:120', 'locale' => ['sometimes', Rule::in(config('cmbd.locales'))],
            'level' => 'sometimes|integer|between:1,9', 'country' => 'sometimes|nullable|string|size:2', 'timezone' => 'sometimes|timezone:all',
            'currency' => ['sometimes', Rule::in(['BDT', 'USD'])], 'daily_goal' => 'sometimes|integer|between:5,500',
            'new_cards_per_day' => 'sometimes|integer|between:0,100', 'bio' => 'sometimes|nullable|string|max:500',
        ]);
        $u = $request->user();
        $u->update(collect($d)->only(['name', 'locale'])->all());
        $p = collect($d)->only(['country', 'timezone', 'currency', 'daily_goal', 'new_cards_per_day', 'bio'])->all();
        if (isset($d['level'])) {
            $p['current_level_id'] = Level::where('status', 'published')->where('number', $d['level'])->value('id')
                ?? throw ValidationException::withMessages(['level' => 'That level is not open yet.']);
        }
        $u->profile->update($p);

        return response()->json(['user' => $this->present($u->fresh())]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $d = $request->validate(['current_password' => 'required|current_password:web', 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $request->user()->forceFill(['password' => $d['password'], 'remember_token' => Str::random(60)])->save();
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($request->user()->getAuthPassword()));
        Audit::log('auth.password_changed', $request->user());

        return response()->json(['ok' => true]);
    }

    /** Personal data is erased. Payment records are kept without a name, because accounts must balance. */
    public function deleteAccount(Request $request): JsonResponse
    {
        $request->validate(['password' => 'required|current_password:web']);
        $u = $request->user();
        abort_if($u->hasRole('super_admin'), 422, 'A super admin account cannot be deleted here.');
        $files = DB::table('speaking_recordings')->where('user_id', $u->id)->get(['disk', 'path']);
        DB::transaction(function () use ($u) {
            foreach (['flashcards', 'user_progress', 'daily_activities', 'bookmarks', 'speaking_recordings', 'writing_submissions', 'test_attempts', 'certificates', 'user_profiles', 'user_roles'] as $t) {
                DB::table($t)->where('user_id', $u->id)->delete();
            }
            DB::table('subscriptions')->where('user_id', $u->id)->whereIn('status', ['active', 'cancelled'])->update(['status' => 'expired', 'ends_at' => now()]);
            DB::table('activity_logs')->where('user_id', $u->id)->update(['ip_address' => null]);
            $u->forceFill([
                'name' => 'Deleted user', 'email' => "deleted-{$u->id}@invalid", 'password' => Str::random(40), 'status' => 'deleted', 'email_verified_at' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'remember_token' => null, 'referred_by' => null,
            ])->save();
        });
        $files->each(fn ($f) => Storage::disk($f->disk)->delete($f->path));

        return $this->logout($request);
    }

    public function twoFactorSetup(Request $request): JsonResponse
    {
        $request->validate(['password' => 'required|current_password:web']);
        $u = $request->user();
        abort_if($u->hasTwoFactor(), 422, 'Two-step sign-in is already on.');
        $u->forceFill(['two_factor_secret' => $secret = $this->totp->secret()])->save();

        return response()->json(['secret' => $secret, 'uri' => $this->totp->uri($secret, $u->email, config('app.name'))]);
    }

    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => 'required|digits:6']);
        $u = $request->user();
        abort_if(! $u->two_factor_secret || $u->hasTwoFactor(), 422, 'Start the setup first.');
        $step = $this->totp->verify($u->two_factor_secret, $d['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right.']);
        }
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $u->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step, 'two_factor_recovery_codes' => array_map(Hash::make(...), $codes)])->save();
        Audit::log('auth.two_factor_on', $u);

        return response()->json(['recovery_codes' => $codes]);
    }

    public function twoFactorDisable(Request $request): JsonResponse
    {
        $request->validate(['password' => 'required|current_password:web']);
        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        Audit::log('auth.two_factor_off', $request->user());

        return response()->json(['ok' => true]);
    }
}
