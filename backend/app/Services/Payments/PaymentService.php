<?php

namespace App\Services\Payments;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\ReferralReward;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\PaymentReceipt;
use App\Services\Audit;
use App\Services\Entitlements;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentService
{
    public function __construct(
        private GatewayRegistry $gateways,
        private SubscriptionService $subscriptions,
        private Settings $settings,
    ) {}

    /** @return array{coupon: ?Coupon, discount: int} */
    public function applyCoupon(?string $code, PlanPrice $price, User $user): array
    {
        if (! $code) {
            return ['coupon' => null, 'discount' => 0];
        }
        $c = Coupon::where('code', Str::upper(trim($code)))->first();
        $used = $c ? $c->redemptions() : null;
        $ok = $c && $c->is_active
            && (! $c->starts_at || $c->starts_at->isPast()) && (! $c->ends_at || $c->ends_at->isFuture())
            && (! $c->plan_id || $c->plan_id === $price->plan_id)
            && ($c->type === 'percent' || $c->currency === $price->currency)
            && ($c->max_redemptions === null || (clone $used)->count() < $c->max_redemptions)
            && (clone $used)->where('user_id', $user->id)->count() < $c->per_user_limit;
        if (! $ok) {
            throw ValidationException::withMessages(['coupon' => 'This coupon cannot be used here.']);
        }
        $off = $c->type === 'percent' ? intdiv($price->amount_minor * min(100, $c->value), 100) : $c->value;

        return ['coupon' => $c, 'discount' => min($off, $price->amount_minor)];
    }

    /**
     * The same idempotency key always returns the same payment, so a double click cannot charge twice.
     *
     * @return array{payment: Payment, redirect: string}
     */
    public function checkout(User $user, PlanPrice $price, string $gatewayCode, string $key, ?string $coupon): array
    {
        $result = config('cmbd.frontend_url').'/billing/result?ref=';
        if ($old = Payment::where(['user_id' => $user->id, 'idempotency_key' => $key])->first()) {
            return ['payment' => $old, 'redirect' => $old->gateway_data['redirect'] ?? $result.$old->reference];
        }
        ['coupon' => $c, 'discount' => $discount] = $this->applyCoupon($coupon, $price, $user);
        $total = $price->amount_minor - $discount;
        $gateway = null;
        if ($total > 0) {
            $gateway = $this->gateways->get($gatewayCode);
            abort_unless($gateway->supports($price->currency), 422, 'This payment method does not support that currency.');
        }
        $payment = Payment::create([
            'reference' => (string) Str::uuid(), 'user_id' => $user->id, 'plan_price_id' => $price->id, 'coupon_id' => $c?->id,
            'idempotency_key' => $key, 'gateway' => $gateway?->code() ?? 'coupon', 'currency' => $price->currency,
            'subtotal_minor' => $price->amount_minor, 'discount_minor' => $discount, 'amount_minor' => $total,
        ]);
        if (! $gateway) {
            $this->settle($payment, new GatewayResult('paid', 'COUPON-'.$payment->reference, 0, $price->currency));

            return ['payment' => $payment->refresh(), 'redirect' => $result.$payment->reference];
        }
        try {
            $redirect = $gateway->initiate($payment);
        } catch (Throwable $e) {
            $payment->update(['status' => 'failed']);
            Log::error('Payment could not be opened', ['payment' => $payment->id, 'error' => $e->getMessage()]);
            abort(502, 'The payment provider did not respond. Nothing was charged. Please try again.');
        }
        $payment->update(['gateway_data' => ['redirect' => $redirect]]);

        return compact('payment', 'redirect');
    }

    /** Browser return and webhook both arrive here; whichever is first settles, the other changes nothing. */
    public function handle(string $gatewayCode, Request $request, string $eventKey): ?Payment
    {
        $gateway = $this->gateways->get($gatewayCode);
        $payment = $gateway->locate($request);
        if (! $payment) {
            return null;
        }
        $result = $gateway->confirm($payment, $request);
        PaymentEvent::firstOrCreate(['gateway' => $gatewayCode, 'event_key' => $eventKey], [
            'payment_id' => $payment->id, 'outcome' => $result->status, 'created_at' => now(),
            'payload' => collect($request->all())->except(['card_no', 'store_passwd', 'verify_sign', 'verify_sign_sha2', 'verify_key'])->all(),
        ]);

        return $this->settle($payment, $result);
    }

    /** The only code that turns a payment into access. */
    public function settle(Payment $payment, GatewayResult $r, ?int $approvedBy = null): Payment
    {
        $settled = false;
        $payment = DB::transaction(function () use ($payment, $r, &$settled) {
            $user = User::lockForUpdate()->findOrFail($payment->user_id);
            $p = Payment::with('price.plan')->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($p->status, ['pending', 'awaiting_review', 'failed', 'cancelled'], true)) {
                return $p;
            }
            if ($r->status !== 'paid') {
                if ($r->status !== 'pending' && $p->status === 'pending') {
                    $p->update(['status' => $r->status]);
                }

                return $p;
            }
            if ($r->amountMinor !== $p->amount_minor || $r->currency !== $p->currency) {
                Log::critical('Payment amount mismatch', ['payment' => $p->id, 'expected' => [$p->amount_minor, $p->currency], 'got' => [$r->amountMinor, $r->currency]]);
                $p->update(['status' => 'awaiting_review', 'gateway_data' => ['mismatch' => [$r->amountMinor, $r->currency]] + ($p->gateway_data ?? [])]);

                return $p;
            }
            $days = $p->price->days();
            $s = $this->subscriptions->grant($user, $p->price->plan, $days, 'payment');
            $p->update([
                'status' => 'paid', 'paid_at' => now(), 'transaction_id' => $r->transactionId, 'subscription_id' => $s->id, 'days_granted' => $days,
                'invoice_number' => 'CMBD-'.now()->format('Y').'-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT),
                'gateway_data' => $r->data + ($p->gateway_data ?? []),
            ]);
            if ($p->coupon_id) {
                CouponRedemption::create(['coupon_id' => $p->coupon_id, 'user_id' => $user->id, 'payment_id' => $p->id]);
            }
            $this->rewardReferrer($user, $p);
            $settled = true;

            return $p;
        });
        if ($settled) {
            Audit::log('payment.paid', $payment, ['amount' => $payment->amount_minor, 'currency' => $payment->currency], $approvedBy ?? $payment->user_id);
            rescue(fn () => $payment->user->notify(new PaymentReceipt($payment)));
        }

        return $payment;
    }

    private function rewardReferrer(User $user, Payment $payment): void
    {
        $days = (int) $this->settings->get('referral_reward_days', 0);
        if ($days < 1 || ! $user->referred_by || $payment->amount_minor === 0 || ReferralReward::where('referred_id', $user->id)->exists()) {
            return;
        }
        $referrer = User::lockForUpdate()->find($user->referred_by);
        if (! $referrer || $referrer->status !== 'active') {
            return;
        }
        ReferralReward::create(['referrer_id' => $referrer->id, 'referred_id' => $user->id, 'payment_id' => $payment->id, 'days' => $days]);
        $plan = Plan::where('code', $this->settings->get('referral_reward_plan', 'basic'))->first();
        // A referrer with a better plan gets the days on that plan instead of a downgrade.
        $current = app(Entitlements::class)->current($referrer);
        $this->subscriptions->grant($referrer, $current && $current->plan->rank > $plan->rank ? $current->plan : $plan, $days, 'referral');
    }

    public function refund(Payment $payment, int $amountMinor, string $reason, User $by): Refund
    {
        $gateway = $payment->gateway === 'coupon' ? null : $this->gateways->get($payment->gateway);
        $refund = DB::transaction(function () use ($payment, $amountMinor, $reason, $by) {
            $p = Payment::lockForUpdate()->findOrFail($payment->id);
            $left = $p->amount_minor - (int) $p->refunds()->whereIn('status', ['processing', 'completed'])->sum('amount_minor');
            if (! in_array($p->status, ['paid', 'partially_refunded'], true) || $amountMinor < 1 || $amountMinor > $left) {
                throw ValidationException::withMessages(['amount' => 'The amount is more than what can still be refunded.']);
            }

            return Refund::create(['payment_id' => $p->id, 'amount_minor' => $amountMinor, 'status' => 'processing', 'reason' => $reason, 'processed_by' => $by->id]);
        });
        try {
            $ref = $gateway?->refund($payment, $amountMinor, $reason);
        } catch (Throwable $e) {
            $refund->update(['status' => 'failed']);
            Log::error('Refund failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);
            abort(502, 'The provider refused the refund: '.$e->getMessage());
        }
        DB::transaction(function () use ($refund, $ref, $payment) {
            $refund->update(['status' => 'completed', 'gateway_reference' => $ref]);
            $p = Payment::with('subscription.user')->lockForUpdate()->findOrFail($payment->id);
            $full = (int) $p->refunds()->where('status', 'completed')->sum('amount_minor') >= $p->amount_minor;
            $p->update(['status' => $full ? 'refunded' : 'partially_refunded']);
            if ($full && $p->subscription) {
                $this->subscriptions->revokeDays($p->subscription, $p->days_granted);
            }
        });
        Audit::log('payment.refunded', $payment, ['amount' => $amountMinor, 'reason' => $reason]);

        return $refund;
    }
}
