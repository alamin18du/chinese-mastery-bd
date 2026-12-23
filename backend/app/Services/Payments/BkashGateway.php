<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** bKash Tokenized Checkout v1.2.0-beta, one-off payments (mode 0011). */
class BkashGateway implements Gateway
{
    private function client(): PendingRequest
    {
        $host = config('cmbd.payments.bkash.live') ? 'https://tokenized.pay.bka.sh' : 'https://tokenized.sandbox.bka.sh';

        return Http::baseUrl($host.'/v1.2.0-beta/tokenized/checkout')->timeout(30)->acceptJson()->asJson();
    }

    private function authed(): PendingRequest
    {
        $c = config('cmbd.payments.bkash');
        $token = Cache::remember('bkash-token-'.($c['live'] ? 'live' : 'sandbox'), 3000, function () use ($c) {
            $r = $this->client()->withHeaders(['username' => $c['username'], 'password' => $c['password']])
                ->post('/token/grant', ['app_key' => $c['app_key'], 'app_secret' => $c['app_secret']])->throw()->json();

            return $r['id_token'] ?? throw new RuntimeException('bKash refused the credentials.');
        });

        return $this->client()->withHeaders(['Authorization' => $token, 'X-APP-Key' => $c['app_key']]);
    }

    public function code(): string
    {
        return 'bkash';
    }

    public function isConfigured(): bool
    {
        $c = config('cmbd.payments.bkash');

        return $c['app_key'] && $c['app_secret'] && $c['username'] && $c['password'];
    }

    public function supports(string $currency): bool
    {
        return $currency === 'BDT';
    }

    public function initiate(Payment $payment): string
    {
        $r = $this->authed()->post('/create', [
            'mode' => '0011', 'payerReference' => (string) $payment->user_id, 'callbackURL' => url('/api/v1/payments/bkash/return'),
            'amount' => number_format($payment->amount_minor / 100, 2, '.', ''), 'currency' => 'BDT', 'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->reference,
        ])->throw()->json();
        if (($r['statusCode'] ?? '') !== '0000' || empty($r['bkashURL'])) {
            throw new RuntimeException('bKash refused the payment: '.($r['statusMessage'] ?? $r['errorMessage'] ?? 'unknown reason'));
        }
        $payment->update(['gateway_session' => $r['paymentID']]);

        return $r['bkashURL'];
    }

    public function locate(Request $request): ?Payment
    {
        return $request->filled('paymentID') ? Payment::where(['gateway' => 'bkash', 'gateway_session' => $request->input('paymentID')])->first() : null;
    }

    public function confirm(Payment $payment, Request $request): GatewayResult
    {
        if (in_array($request->input('status'), ['cancel', 'failure'], true)) {
            return new GatewayResult($request->input('status') === 'cancel' ? 'cancelled' : 'failed');
        }
        $id = ['paymentID' => $payment->gateway_session];
        $r = $this->authed()->post('/execute', $id)->json() ?? [];
        if (($r['transactionStatus'] ?? '') !== 'Completed') {
            // Already executed, or the reply was lost: ask for the current state instead of guessing.
            $r = $this->authed()->post('/payment/status', $id)->throw()->json() ?? [];
        }
        if (($r['transactionStatus'] ?? '') !== 'Completed' || ($r['merchantInvoiceNumber'] ?? $r['merchantInvoice'] ?? '') !== $payment->reference) {
            return new GatewayResult('failed', data: ['message' => $r['statusMessage'] ?? null]);
        }

        return new GatewayResult('paid', $r['trxID'], (int) round((float) $r['amount'] * 100), $r['currency'] ?? 'BDT');
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): string
    {
        $r = $this->authed()->post('/payment/refund', [
            'paymentID' => $payment->gateway_session, 'trxID' => $payment->transaction_id,
            'amount' => number_format($amountMinor / 100, 2, '.', ''), 'sku' => 'subscription', 'reason' => $reason,
        ])->throw()->json();
        if (empty($r['refundTrxID'])) {
            throw new RuntimeException('Refund refused: '.($r['statusMessage'] ?? $r['errorMessage'] ?? 'unknown reason'));
        }

        return $r['refundTrxID'];
    }
}
