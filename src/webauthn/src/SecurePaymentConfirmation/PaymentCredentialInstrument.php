<?php

declare(strict_types=1);

namespace Webauthn\SecurePaymentConfirmation;

class PaymentCredentialInstrument
{
    public function __construct(
        public readonly string $displayName,
        public readonly string $icon,
        public readonly bool $iconMustBeShown = true,
    ) {
    }

    public static function create(string $displayName, string $icon, bool $iconMustBeShown = true): self
    {
        return new self($displayName, $icon, $iconMustBeShown);
    }
}
