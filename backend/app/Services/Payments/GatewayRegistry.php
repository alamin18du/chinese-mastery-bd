<?php

namespace App\Services\Payments;

class GatewayRegistry
{
    private const GATEWAYS = [
        'sslcommerz' => SslCommerzGateway::class,
        'bkash' => BkashGateway::class,
        'stripe' => StripeGateway::class,
        'manual' => ManualGateway::class,
        'sandbox' => SandboxGateway::class,
    ];

    public function get(string $code): Gateway
    {
        abort_unless(isset(self::GATEWAYS[$code]), 404);
        $g = app(self::GATEWAYS[$code]);
        abort_unless($g->isConfigured(), 422, 'This payment method is not available.');

        return $g;
    }

    /** @return list<string> */
    public function available(string $currency): array
    {
        return collect(self::GATEWAYS)->map(fn ($c) => app($c))
            ->filter(fn (Gateway $g) => $g->isConfigured() && $g->supports($currency))->keys()->all();
    }
}
