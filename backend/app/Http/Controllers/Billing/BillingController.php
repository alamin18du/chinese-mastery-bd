<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SubscriptionService;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    private function price(Request $r): PlanPrice
    {
        return PlanPrice::with('plan')->where('is_active', true)->whereHas('plan', fn ($q) => $q->where('is_active', true)->where('rank', '>', 0))->findOrFail($r->integer('price_id'));
    }

    public function checkCoupon(Request $r): JsonResponse
    {
        $r->validate(['price_id' => 'required|integer', 'coupon' => 'required|string|max:40']);
        $p = $this->price($r);
        $c = $this->payments->applyCoupon($r->input('coupon'), $p, $r->user());

        return response()->json(['subtotal' => $p->amount_minor, 'discount' => $c['discount'], 'total' => $p->amount_minor - $c['discount'], 'currency' => $p->currency]);
    }

    public function checkout(Request $r): JsonResponse
    {
        $d = $r->validate(['price_id' => 'required|integer', 'gateway' => 'required|string|max:20', 'coupon' => 'nullable|string|max:40', 'idempotency_key' => 'required|string|min:16|max:80']);
        $x = $this->payments->checkout($r->user(), $this->price($r), $d['gateway'], $d['idempotency_key'], $d['coupon'] ?? null);

        return response()->json(['reference' => $x['payment']->reference, 'redirect' => $x['redirect']], 201);
    }

    private function mine(Request $r, string $reference): Payment
    {
        return Payment::with('price.plan', 'subscription', 'refunds')->where(['user_id' => $r->user()->id, 'reference' => $reference])->firstOrFail();
    }

    private function present(Payment $p): array
    {
        return [
            'reference' => $p->reference, 'status' => $p->status, 'gateway' => $p->gateway, 'plan' => $p->price->plan->name, 'interval' => $p->price->interval, 'currency' => $p->currency,
            'subtotal' => $p->subtotal_minor, 'discount' => $p->discount_minor, 'total' => $p->amount_minor, 'invoice_number' => $p->invoice_number, 'transaction_id' => $p->transaction_id,
            'created_at' => $p->created_at, 'paid_at' => $p->paid_at, 'access_until' => $p->subscription?->ends_at,
            'refunded' => (int) $p->refunds->where('status', 'completed')->sum('amount_minor'),
        ];
    }

    public function overview(Request $r): JsonResponse
    {
        return response()->json([
            'subscriptions' => Subscription::with('plan')->where('user_id', $r->user()->id)->latest('id')->limit(10)->get()
                ->map(fn ($s) => ['id' => $s->id, 'plan' => $s->plan->name, 'status' => $s->status, 'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at, 'origin' => $s->origin]),
            'payments' => Payment::with('price.plan', 'subscription', 'refunds')->where('user_id', $r->user()->id)->latest('id')->limit(50)->get()->map($this->present(...)),
        ]);
    }

    public function show(Request $r, string $reference, Settings $settings): JsonResponse
    {
        $p = $this->mine($r, $reference);

        return response()->json(['data' => $this->present($p) + [
            'customer' => ['name' => $r->user()->name, 'email' => $r->user()->email], 'seller' => $settings->get('business_details'),
            'instructions' => $p->gateway === 'manual' && $p->status === 'pending' ? $settings->get('manual_payment_instructions') : null,
        ]]);
    }

    public function submitManual(Request $r, string $reference): JsonResponse
    {
        $d = $r->validate(['transaction_id' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('payments', 'transaction_id')->where('gateway', 'manual')], 'sender' => 'required|string|max:40']);
        $p = $this->mine($r, $reference);
        abort_unless($p->gateway === 'manual' && $p->status === 'pending', 422, 'This payment is not waiting for a transaction ID.');
        $p->update(['status' => 'awaiting_review', 'transaction_id' => strtoupper($d['transaction_id']), 'gateway_data' => ['sender' => $d['sender']] + ($p->gateway_data ?? [])]);

        return response()->json(['ok' => true]);
    }

    public function cancel(Request $r, int $id, SubscriptionService $subscriptions): JsonResponse
    {
        $s = Subscription::where(['user_id' => $r->user()->id, 'status' => 'active'])->findOrFail($id);
        $subscriptions->cancel($s);

        return response()->json(['ends_at' => $s->ends_at]);
    }

    /** Where providers send the learner's browser back. It shows a result page and never decides anything itself. */
    public function gatewayReturn(Request $r, string $gateway): RedirectResponse
    {
        $p = $this->payments->handle($gateway, $r, 'return:'.sha1(json_encode([$r->input('tran_id'), $r->input('val_id'), $r->input('paymentID'), $r->input('session_id'), $r->input('ref'), $r->input('status'), $r->input('outcome')])));

        return redirect()->away(config('cmbd.frontend_url').'/billing/result?ref='.($p?->reference ?? ''), 303);
    }

    public function webhook(Request $r, string $gateway): JsonResponse
    {
        $this->payments->handle($gateway, $r, 'webhook:'.($gateway === 'stripe' ? $r->input('id') : sha1($r->getContent())));

        return response()->json(['received' => true]);
    }
}
