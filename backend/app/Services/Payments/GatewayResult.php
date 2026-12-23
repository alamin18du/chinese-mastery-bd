<?php

namespace App\Services\Payments;

/** What a gateway told our server, after the server itself asked or checked a signature. */
final readonly class GatewayResult
{
    public function __construct(
        public string $status,                 // paid | pending | failed | cancelled
        public ?string $transactionId = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public array $data = [],
    ) {}
}
