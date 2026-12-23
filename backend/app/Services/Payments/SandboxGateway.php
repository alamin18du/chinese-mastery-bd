<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** Simulated provider for development and automated tests. Cannot exist in production. */
class SandboxGateway implements Gateway
{
    public function code(): string
    {
        return 'sandbox';
    }

    public function isConfigured(): bool
    {
        return ! app()->isProduction() && config('cmbd.payments.sandbox.enabled');
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function initiate(Payment $payment): string
    {
        $url = fn (string $outcome) => URL::temporarySignedRoute('payments.return', now()->addHour(), ['gateway' => 'sandbox', 'ref' => $payment->reference, 'outcome' => $outcome], absolute: false);

        return config('cmbd.frontend_url').'/billing/sandbox?'.http_build_query(['paid' => $url('paid'), 'failed' => $url('failed'), 'cancelled' => $url('cancelled')]);
    }

    public function locate(Request $request): ?Payment
    {
        return Payment::where(['gateway' => 'sandbox', 'reference' => $request->query('ref')])->first();
    }

    public function confirm(Payment $payment, Request $request): GatewayResult
    {
        abort_unless($request->hasValidSignature(absolute: false), 403);
        $o = $request->query('outcome');

        return $o === 'paid' ? new GatewayResult('paid', 'SBX-'.$payment->reference, $payment->amount_minor, $payment->currency) : new GatewayResult($o);
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): string
    {
        return 'SBX-R-'.$payment->id.'-'.$amountMinor;
    }
}
