<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** SSLCOMMERZ v4: cards, bKash, Nagad, Rocket and banks behind one hosted page. */
class SslCommerzGateway implements Gateway
{
    private function base(): string
    {
        return config('cmbd.payments.sslcommerz.live') ? 'https://securepay.sslcommerz.com' : 'https://sandbox.sslcommerz.com';
    }

    private function credentials(): array
    {
        return ['store_id' => config('cmbd.payments.sslcommerz.store_id'), 'store_passwd' => config('cmbd.payments.sslcommerz.store_password')];
    }

    public function code(): string
    {
        return 'sslcommerz';
    }

    public function isConfigured(): bool
    {
        return config('cmbd.payments.sslcommerz.store_id') && config('cmbd.payments.sslcommerz.store_password');
    }

    public function supports(string $currency): bool
    {
        return in_array($currency, ['BDT', 'USD'], true);
    }

    public function initiate(Payment $payment): string
    {
        $back = url('/api/v1/payments/sslcommerz/return');
        $u = $payment->user;
        $r = Http::asForm()->timeout(30)->post($this->base().'/gwprocess/v4/api.php', $this->credentials() + [
            'total_amount' => number_format($payment->amount_minor / 100, 2, '.', ''),
            'currency' => $payment->currency,
            'tran_id' => $payment->reference,
            'success_url' => $back, 'fail_url' => $back, 'cancel_url' => $back,
            'ipn_url' => url('/api/v1/webhooks/sslcommerz'),
            'cus_name' => $u->name, 'cus_email' => $u->email, 'cus_phone' => 'N/A',
            'cus_add1' => 'N/A', 'cus_city' => 'N/A', 'cus_country' => $u->profile->country ?: 'Bangladesh',
            'shipping_method' => 'NO', 'num_of_item' => 1,
            'product_name' => 'Subscription', 'product_category' => 'Education', 'product_profile' => 'non-physical-goods',
        ])->throw()->json();
        if (($r['status'] ?? '') !== 'SUCCESS' || empty($r['GatewayPageURL'])) {
            throw new RuntimeException('SSLCOMMERZ refused the session: '.($r['failedreason'] ?? 'unknown reason'));
        }
        $payment->update(['gateway_session' => $r['sessionkey'] ?? null]);

        return $r['GatewayPageURL'];
    }

    public function locate(Request $request): ?Payment
    {
        return Payment::where(['gateway' => 'sslcommerz', 'reference' => (string) $request->input('tran_id')])->first();
    }

    public function confirm(Payment $payment, Request $request): GatewayResult
    {
        $status = strtoupper((string) $request->input('status'));
        if ($status === 'CANCELLED') {
            return new GatewayResult('cancelled');
        }
        if (! $request->filled('val_id')) {
            return new GatewayResult($status === 'FAILED' ? 'failed' : 'pending');
        }
        $r = Http::timeout(30)->get($this->base().'/validator/api/validationserverAPI.php', $this->credentials() + [
            'val_id' => $request->input('val_id'), 'format' => 'json', 'v' => 1,
        ])->throw()->json();
        if (! in_array($r['status'] ?? '', ['VALID', 'VALIDATED'], true) || ($r['tran_id'] ?? '') !== $payment->reference) {
            return new GatewayResult('failed', data: ['status' => $r['status'] ?? null]);
        }

        return new GatewayResult(
            // risk_level 1 is held for a person to look at, as the provider advises.
            ($r['risk_level'] ?? '0') == '1' ? 'pending' : 'paid',
            $r['bank_tran_id'] ?? $r['val_id'],
            (int) round(((float) ($r['currency_amount'] ?? $r['amount'] ?? 0)) * 100),
            $r['currency_type'] ?? $r['currency'] ?? null,
            ['val_id' => $r['val_id'] ?? null, 'card_type' => $r['card_type'] ?? null, 'risk_level' => $r['risk_level'] ?? null],
        );
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): string
    {
        $r = Http::timeout(30)->get($this->base().'/validator/api/merchantTransIDvalidationAPI.php', $this->credentials() + [
            'bank_tran_id' => $payment->transaction_id, 'refund_trans_id' => 'R'.now()->format('ymdHisv'),
            'refund_amount' => number_format($amountMinor / 100, 2, '.', ''), 'refund_remarks' => $reason, 'refe_id' => $payment->reference, 'format' => 'json',
        ])->throw()->json();
        if (! in_array($r['status'] ?? '', ['success', 'processing'], true)) {
            throw new RuntimeException('Refund refused: '.($r['errorReason'] ?? 'unknown reason'));
        }

        return (string) ($r['refund_ref_id'] ?? '');
    }
}
