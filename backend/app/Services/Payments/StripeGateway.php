<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Stripe Checkout, one-off payments. Needs a business in a country where Stripe opens accounts. */
class StripeGateway implements Gateway
{
    private function client(): PendingRequest
    {
        return Http::baseUrl('https://api.stripe.com/v1')->withToken(config('cmbd.payments.stripe.secret'))->asForm()->timeout(30);
    }

    public function code(): string
    {
        return 'stripe';
    }

    public function isConfigured(): bool
    {
        return config('cmbd.payments.stripe.secret') && config('cmbd.payments.stripe.webhook_secret');
    }

    public function supports(string $currency): bool
    {
        return $currency === 'USD';
    }

    public function initiate(Payment $payment): string
    {
        $r = $this->client()->withHeaders(['Idempotency-Key' => $payment->reference])->post('/checkout/sessions', [
            'mode' => 'payment', 'client_reference_id' => $payment->reference, 'customer_email' => $payment->user->email,
            'success_url' => url('/api/v1/payments/stripe/return').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => config('cmbd.frontend_url').'/pricing',
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($payment->currency), 'unit_amount' => $payment->amount_minor,
                'product_data' => ['name' => 'Chinese Mastery BD: '.$payment->price->plan->name.' ('.$payment->price->interval.')'],
            ]]],
        ])->throw()->json();
        $payment->update(['gateway_session' => $r['id']]);

        return $r['url'];
    }

    public function locate(Request $request): ?Payment
    {
        $id = $request->input('session_id') ?? $request->input('data.object.id');

        return $id ? Payment::where(['gateway' => 'stripe', 'gateway_session' => $id])->first() : null;
    }

    public function confirm(Payment $payment, Request $request): GatewayResult
    {
        if ($request->hasHeader('Stripe-Signature')) {
            abort_unless($this->signatureIsValid($request), 400, 'Bad signature.');
        }
        // The session is fetched again in both cases, so the amounts always come from Stripe.
        $s = $this->client()->get('/checkout/sessions/'.$payment->gateway_session)->throw()->json();
        if (($s['client_reference_id'] ?? '') !== $payment->reference) {
            return new GatewayResult('failed');
        }
        if ($s['payment_status'] !== 'paid') {
            return new GatewayResult($s['status'] === 'expired' ? 'cancelled' : 'pending');
        }

        return new GatewayResult('paid', $s['payment_intent'], (int) $s['amount_total'], strtoupper($s['currency']));
    }

    private function signatureIsValid(Request $request): bool
    {
        $time = null;
        $signatures = [];
        foreach (explode(',', $request->header('Stripe-Signature')) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            if ($k === 't') {
                $time = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if (! $time || abs(time() - $time) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $time.'.'.$request->getContent(), config('cmbd.payments.stripe.webhook_secret'));

        return collect($signatures)->contains(fn ($s) => hash_equals($expected, $s));
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): string
    {
        return $this->client()->post('/refunds', ['payment_intent' => $payment->transaction_id, 'amount' => $amountMinor])->throw()->json('id');
    }
}
