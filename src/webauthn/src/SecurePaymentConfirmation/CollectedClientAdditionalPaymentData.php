<?php

declare(strict_types=1);

namespace Webauthn\SecurePaymentConfirmation;

class CollectedClientAdditionalPaymentData
{
    public function __construct(
        public readonly string $rpId,
        public readonly string $topOrigin,
        public readonly string $payeeName,
        public readonly string $payeeOrigin,
        public readonly PaymentCurrencyAmount $total,
        public readonly PaymentCredentialInstrument $instrument,
    ) {
    }

    public static function create(
        string $rpId,
        string $topOrigin,
        string $payeeName,
        string $payeeOrigin,
        PaymentCurrencyAmount $total,
        PaymentCredentialInstrument $instrument
    ): self {
        return new self($rpId, $topOrigin, $payeeName, $payeeOrigin, $total, $instrument);
    }
}
