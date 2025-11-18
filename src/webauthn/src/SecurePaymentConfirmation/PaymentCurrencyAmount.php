<?php

declare(strict_types=1);

namespace Webauthn\SecurePaymentConfirmation;

class PaymentCurrencyAmount
{
    public function __construct(
        public readonly string $currency,
        public readonly string $value,
    ) {
    }

    public static function create(string $currency, string $value): self
    {
        return new self($currency, $value);
    }
}
