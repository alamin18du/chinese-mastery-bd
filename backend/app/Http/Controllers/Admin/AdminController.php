<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\GrammarPoint;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Refund;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\TestAttempt;
use App\Models\User;
use App\Models\Word;
use App\Services\Audit;
use App\Services\Payments\GatewayResult;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SubscriptionService;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    private function paging($p, callable $map): JsonResponse
    {
        return response()->json(['data' => $p->getCollection()->map($map)->values(), 'meta' => ['page' => $p->currentPage(), 'pages' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function overview(): JsonResponse
    {
        $review = fn ($class) => ['total' => $class::where('status', 'published')->count(), 'unreviewed' => $class::where('status', 'published')->whereNull('human_verified_at')->count(), 'waiting' => $class::where('status', 'review')->count()];

        return response()->json([
            'users' => ['total' => User::where('status', 'active')->count(), 'new_7d' => User::where('created_at', '>=', now()->subDays(7))->count(), 'active_7d' => DB::table('daily_activities')->where('day', '>=', now()->subDays(7)->toDateString())->distinct()->count('user_id')],
            'subscribers' => Subscription::whereIn('status', ['active', 'cancelled'])->where('starts_at', '<=', now())->where('ends_at', '>', now())->distinct()->count('user_id'),
            'revenue_30d' => $this->netRevenue(now()->subDays(30)), 'payments_waiting' => Payment::where('status', 'awaiting_review')->count(),
            'content' => ['words' => $review(Word::class), 'grammar' => $review(GrammarPoint::class)],
            'signups' => $this->daily('users', 'created_at'), 'activity' => $this->daily('daily_activities', 'day', 'count(distinct user_id)'),
        ]);
    }

    private function daily(string $table, string $column, string $what = 'count(*)', int $days = 30): array
    {
        // Days as people in Bangladesh count them. daily_activities already holds local dates.
        $today = now('Asia/Dhaka')->startOfDay();
        $local = $column === 'day' ? 'day' : "date(date_add($column, interval 6 hour))";
        $rows = DB::table($table)->whereRaw("$local >= ?", [$today->copy()->subDays($days - 1)->toDateString()])->groupByRaw($local)->selectRaw("$local d, $what n")->pluck('n', 'd');

        return array_map(fn ($i) => ['day' => $d = $today->copy()->subDays($i)->toDateString(), 'count' => (int) ($rows[$d] ?? 0)], range($days - 1, 0));
    }

    private function netRevenue($since): array
    {
        $paid = Payment::where('paid_at', '>=', $since)->groupBy('currency')->selectRaw('currency, sum(amount_minor) n')->pluck('n', 'currency');
        $back = Refund::join('payments as p', 'p.id', '=', 'refunds.payment_id')->where('refunds.status', 'completed')->where('refunds.updated_at', '>=', $since)->groupBy('p.currency')->selectRaw('p.currency, sum(refunds.amount_minor) n')->pluck('n', 'currency');

        return $paid->keys()->merge($back->keys())->unique()->mapWithKeys(fn ($c) => [$c => (int) ($paid[$c] ?? 0) - (int) ($back[$c] ?? 0)])->all();
    }

    public function reports(): JsonResponse
    {
        return response()->json([
            'revenue' => Payment::whereNotNull('paid_at')->where('paid_at', '>=', now()->subMonths(11)->startOfMonth())->groupByRaw("date_format(paid_at, '%Y-%m'), currency")->orderBy('month')
                ->selectRaw("date_format(paid_at, '%Y-%m') month, currency, count(*) payments, sum(amount_minor) amount")->get()->map(fn ($x) => ['month' => $x->month, 'currency' => $x->currency, 'payments' => (int) $x->payments, 'amount' => (int) $x->amount]),
            'plans' => Subscription::join('plans', 'plans.id', '=', 'subscriptions.plan_id')->whereIn('subscriptions.status', ['active', 'cancelled'])->where('starts_at', '<=', now())->where('ends_at', '>', now())->groupBy('plans.name')->selectRaw('plans.name, count(distinct user_id) n')->pluck('n', 'name'),
            'levels' => DB::table('user_profiles')->join('levels', 'levels.id', '=', 'user_profiles.current_level_id')->groupBy('levels.name')->selectRaw('levels.name, count(*) n')->pluck('n', 'name'),
            'countries' => DB::table('user_profiles')->whereNotNull('country')->groupBy('country')->orderByRaw('count(*) desc')->limit(12)->selectRaw('country, count(*) n')->pluck('n', 'country'),
            'tests' => TestAttempt::join('tests', 'tests.id', '=', 'test_attempts.test_id')->where('test_attempts.status', 'submitted')->groupBy('tests.slug')->orderByRaw('count(*) desc')->limit(15)
                ->selectRaw('tests.slug, count(*) attempts, round(avg(score * 100 / nullif(max_score, 0))) average')->get(),
            'hard_questions' => DB::table('test_answers')->join('questions', 'questions.id', '=', 'test_answers.question_id')->whereNotNull('is_correct')->groupBy('questions.id', 'questions.code', 'questions.stem_zh')->havingRaw('count(*) >= 5')
                ->orderByRaw('avg(is_correct)')->limit(15)->selectRaw('questions.id, questions.code, questions.stem_zh, count(*) answers, round(avg(is_correct) * 100) correct_percent')->get(),
            'coupons' => DB::table('coupon_redemptions')->join('coupons', 'coupons.id', '=', 'coupon_redemptions.coupon_id')->join('payments', 'payments.id', '=', 'coupon_redemptions.payment_id')->groupBy('coupons.code', 'payments.currency')->selectRaw('coupons.code, payments.currency, count(*) uses, sum(payments.discount_minor) discount')->get(),
        ]);
    }

    // ---- users and roles -------------------------------------------------------------------------------------

    public function users(Request $r): JsonResponse
    {
        $q = User::with('roles', 'profile.currentLevel')->where('status', '!=', 'deleted')->latest('id');
        if ($r->filled('q')) {
            $like = '%'.addcslashes($r->input('q'), '%_\\').'%';
            $q->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }
        if ($r->filled('role')) {
            $q->whereHas('roles', fn ($x) => $x->where('name', $r->input('role')));
        }

        return $this->paging($q->paginate(25), fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status, 'verified' => $u->hasVerifiedEmail(), 'roles' => $u->roles->pluck('name'), 'level' => $u->profile?->currentLevel?->number, 'created_at' => $u->created_at, 'last_login_at' => $u->last_login_at]);
    }

    public function showUser(int $id): JsonResponse
    {
        $u = User::with('roles', 'profile.currentLevel')->findOrFail($id);

        return response()->json(['data' => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status, 'verified' => $u->hasVerifiedEmail(), 'two_factor' => $u->hasTwoFactor(), 'roles' => $u->roles->pluck('name'), 'country' => $u->profile?->country, 'level' => $u->profile?->currentLevel?->number, 'created_at' => $u->created_at, 'last_login_at' => $u->last_login_at,
            'activity' => ['cards' => $u->flashcards()->count(), 'lessons' => DB::table('user_progress')->where(['user_id' => $id, 'trackable_type' => 'lesson', 'status' => 'completed'])->count(), 'tests' => TestAttempt::where(['user_id' => $id, 'status' => 'submitted'])->count()],
            'subscriptions' => Subscription::with('plan')->where('user_id', $id)->latest('id')->limit(10)->get()->map(fn ($s) => ['id' => $s->id, 'plan' => $s->plan->name, 'status' => $s->status, 'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at, 'origin' => $s->origin]),
        ]]);
    }

    public function updateUser(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['status' => 'sometimes|in:active,suspended', 'roles' => 'sometimes|array', 'roles.*' => 'exists:roles,name']);
        $u = User::with('roles')->findOrFail($id);
        $me = $r->user();
        abort_if($u->id === $me->id, 422, 'You cannot change your own access.');
        abort_if($u->hasRole('super_admin') && ! $me->hasRole('super_admin'), 403, 'Only a super admin can change a super admin.');
        if (isset($d['status'])) {
            $u->forceFill(['status' => $d['status']])->save();
        }
        if (isset($d['roles'])) {
            abort_unless($me->hasPermission('roles.manage'), 403, 'You cannot assign roles.');
            abort_if(in_array('super_admin', $d['roles'], true) && ! $me->hasRole('super_admin'), 403, 'Only a super admin can appoint a super admin.');
            $u->roles()->sync(Role::whereIn('name', $d['roles'])->pluck('id'));
        }
        Audit::log('user.updated', $u, $d);

        return response()->json(['ok' => true]);
    }

    public function sendReset(int $id): JsonResponse
    {
        Password::sendResetLink(['email' => User::where('status', 'active')->findOrFail($id)->email]);

        return response()->json(['ok' => true]);
    }

    public function grantPlan(Request $r, int $id, SubscriptionService $subs): JsonResponse
    {
        $d = $r->validate(['plan' => 'required|exists:plans,code', 'days' => 'required|integer|between:1,730', 'reason' => 'required|string|max:300']);
        $s = DB::transaction(function () use ($id, $d, $subs) {
            return $subs->grant(User::lockForUpdate()->findOrFail($id), Plan::where('code', $d['plan'])->where('rank', '>', 0)->firstOrFail(), $d['days'], 'admin');
        });
        Audit::log('subscription.granted', $s, $d);

        return response()->json(['ends_at' => $s->ends_at], 201);
    }

    public function roles(): JsonResponse
    {
        return response()->json(['permissions' => Permission::orderBy('id')->get(['name', 'label']), 'data' => Role::with('permissions')->orderBy('id')->get()->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'label' => $x->label, 'permissions' => $x->permissions->pluck('name')])]);
    }

    public function updateRole(Request $r, Role $role): JsonResponse
    {
        $d = $r->validate(['permissions' => 'present|array', 'permissions.*' => 'exists:permissions,name']);
        abort_if(in_array($role->name, ['super_admin', 'student'], true), 422, 'This role is fixed.');
        $role->permissions()->sync(Permission::whereIn('name', $d['permissions'])->pluck('id'));
        Audit::log('role.updated', $role, $d);

        return response()->json(['ok' => true]);
    }

    // ---- money -----------------------------------------------------------------------------------------------

    public function payments(Request $r): JsonResponse
    {
        $q = Payment::with('user:id,name,email', 'price.plan', 'refunds', 'coupon:id,code')->latest('id');
        foreach (['status', 'gateway', 'currency'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->input($f));
            }
        }
        if ($r->filled('q')) {
            $s = $r->input('q');
            $q->where(fn ($x) => $x->where('invoice_number', $s)->orWhere('transaction_id', $s)->orWhere('reference', $s)->orWhereHas('user', fn ($u) => $u->where('email', 'like', addcslashes($s, '%_\\').'%')));
        }

        return $this->paging($q->paginate(25), fn ($p) => [
            'id' => $p->id, 'reference' => $p->reference, 'invoice_number' => $p->invoice_number, 'user' => $p->user->only(['id', 'name', 'email']), 'plan' => $p->price->plan->name, 'interval' => $p->price->interval, 'gateway' => $p->gateway, 'status' => $p->status, 'currency' => $p->currency, 'amount' => $p->amount_minor, 'discount' => $p->discount_minor,
            'coupon' => $p->coupon?->code, 'transaction_id' => $p->transaction_id, 'sender' => $p->gateway_data['sender'] ?? null, 'mismatch' => $p->gateway_data['mismatch'] ?? null, 'refunded' => (int) $p->refunds->where('status', 'completed')->sum('amount_minor'), 'created_at' => $p->created_at, 'paid_at' => $p->paid_at,
        ]);
    }

    /** A person has checked that the money arrived (or did not). */
    public function decidePayment(Request $r, Payment $payment, PaymentService $payments): JsonResponse
    {
        $d = $r->validate(['approve' => 'required|boolean', 'note' => 'nullable|string|max:300']);
        abort_unless($payment->status === 'awaiting_review', 409, 'This payment is not waiting for review.');
        if ($d['approve']) {
            $payment = $payments->settle($payment, new GatewayResult('paid', $payment->transaction_id ?? 'ADMIN-'.$payment->id, $payment->amount_minor, $payment->currency), $r->user()->id);
        } else {
            $payment->update(['status' => 'failed', 'transaction_id' => null, 'gateway_data' => ['rejected' => $payment->transaction_id] + ($payment->gateway_data ?? [])]);
        }
        Audit::log($d['approve'] ? 'payment.approved' : 'payment.rejected', $payment, $d);

        return response()->json(['status' => $payment->status]);
    }

    public function refund(Request $r, Payment $payment, PaymentService $payments): JsonResponse
    {
        $d = $r->validate(['amount' => 'required|numeric|min:0.01', 'reason' => 'required|string|max:300']);
        $x = $payments->refund($payment, (int) round($d['amount'] * 100), $d['reason'], $r->user());

        return response()->json(['status' => $x->status], 201);
    }

    public function exportPayments(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['invoice', 'date', 'email', 'plan', 'interval', 'gateway', 'transaction', 'currency', 'amount', 'discount', 'refunded', 'status'], escape: '');
            $safe = fn ($v) => preg_replace('/^(?=[=+@\-])/', "'", (string) $v);
            Payment::with('user:id,email', 'price.plan', 'refunds')->whereNotNull('paid_at')->orderBy('id')->chunk(500, function ($rows) use ($out, $safe) {
                foreach ($rows as $p) {
                    fputcsv($out, array_map($safe, [$p->invoice_number, $p->paid_at, $p->user->email, $p->price->plan->name, $p->price->interval, $p->gateway, $p->transaction_id, $p->currency, number_format($p->amount_minor / 100, 2, '.', ''), number_format($p->discount_minor / 100, 2, '.', ''), number_format($p->refunds->where('status', 'completed')->sum('amount_minor') / 100, 2, '.', ''), $p->status]), escape: '');
                }
            });
        }, 'payments-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function subscriptions(Request $r): JsonResponse
    {
        $q = Subscription::with('user:id,name,email', 'plan')->latest('id');
        if ($r->filled('status')) {
            $q->where('status', $r->input('status'));
        }

        return $this->paging($q->paginate(25), fn ($s) => ['id' => $s->id, 'user' => $s->user->only(['id', 'name', 'email']), 'plan' => $s->plan->name, 'status' => $s->status, 'origin' => $s->origin, 'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at]);
    }

    // ---- settings and logs -----------------------------------------------------------------------------------

    public function settings(): JsonResponse
    {
        return response()->json(['data' => SystemSetting::orderBy('key')->get(['key', 'value', 'is_public'])]);
    }

    public function updateSettings(Request $r, Settings $settings): JsonResponse
    {
        $d = $r->validate(['key' => 'required|exists:system_settings,key', 'value' => 'present']);
        $old = $settings->get($d['key']);
        abort_if($old !== null && $d['value'] !== null && gettype($old) !== gettype($d['value']), 422, 'The value has the wrong form.');
        $settings->set($d['key'], $d['value']);
        Audit::log('settings.updated', null, ['key' => $d['key']]);

        return response()->json(['ok' => true]);
    }

    public function logs(Request $r): JsonResponse
    {
        $q = ActivityLog::with('user:id,name')->latest('id');
        if ($r->filled('q')) {
            $q->where('action', 'like', addcslashes($r->input('q'), '%_\\').'%');
        }

        return $this->paging($q->paginate(50), fn ($l) => ['id' => $l->id, 'action' => $l->action, 'user' => $l->user?->name, 'subject' => $l->subject_type ? $l->subject_type.' #'.$l->subject_id : null, 'details' => $l->details, 'ip' => $l->ip_address, 'at' => $l->created_at]);
    }
}
