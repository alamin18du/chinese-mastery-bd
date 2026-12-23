<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\Settings;
use Illuminate\Http\Request;

/**
 * For the time before a merchant account is approved: the learner sends money by hand and
 * enters the transaction ID, then an administrator checks it. Nothing is unlocked automatically.
 */
class ManualGateway implements Gateway
{
    public function __construct(private Settings $settings) {}

    public function code(): string
    {
        return 'manual';
    }

    public function isConfigured(): bool
    {
        return trim((string) $this->settings->get('manual_payment_instructions', '')) !== '';
    }

    public function supports(string $currency): bool
    {
        return $currency === 'BDT';
    }

    public function initiate(Payment $payment): string
    {
        return config('cmbd.frontend_url').'/billing/manual?ref='.$payment->reference;
    }

    public function locate(Request $request): ?Payment
    {
        return null;
    }

    public function confirm(Payment $payment, Request $request): GatewayResult
    {
        return new GatewayResult('pending');
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): string
    {
        return 'manual';   // the administrator returns the money by hand and records it here
    }
}
