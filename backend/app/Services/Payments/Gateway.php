<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/** Add a provider by implementing this and listing it in GatewayRegistry. */
interface Gateway
{
    public function code(): string;

    /** False until its credentials are present, which also hides it at checkout. */
    public function isConfigured(): bool;

    public function supports(string $currency): bool;

    /** Opens the payment with the provider and returns the address to send the learner to. */
    public function initiate(Payment $payment): string;

    /** Finds our payment in a browser return or webhook. The content is still untrusted here. */
    public function locate(Request $request): ?Payment;

    /** Confirms the outcome server to server, or by signature. Never by trusting the request alone. */
    public function confirm(Payment $payment, Request $request): GatewayResult;

    /** @return string provider's refund reference */
    public function refund(Payment $payment, int $amountMinor, string $reason): string;
}
