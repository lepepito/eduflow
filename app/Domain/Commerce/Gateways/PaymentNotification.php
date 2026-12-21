<?php

namespace App\Domain\Commerce\Gateways;

final class PaymentNotification
{
    public function __construct(
        public readonly string $orderReference,
        public readonly string $gatewayReference,
        public readonly bool $succeeded,
        public readonly int $amountCents,
    ) {}
}
