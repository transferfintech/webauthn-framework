<?php

declare(strict_types=1);

namespace Webauthn\Tests\Unit\SecurePaymentConfirmation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\CollectedClientPaymentData;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;

/**
 * @internal
 */
final class CollectedClientPaymentDataTest extends TestCase
{
    #[Test]
    public function collectedClientPaymentDataCanBeCreated(): void
    {
        // Given
        $total = PaymentCurrencyAmount::create('USD', '150.00');
        $instrument = PaymentCredentialInstrument::create(
            'Visa •••• 1234',
            'https://example.com/visa-icon.png'
        );
        $additionalData = CollectedClientAdditionalPaymentData::create(
            'example.com',
            'https://merchant.example.com',
            'Merchant Store',
            'https://merchant.example.com',
            $total,
            $instrument
        );

        // When
        $paymentData = CollectedClientPaymentData::create($additionalData);

        // Then
        static::assertSame($additionalData, $paymentData->payment);
    }

    #[Test]
    public function collectedClientPaymentDataCanBeCreatedWithConstructor(): void
    {
        // Given
        $total = new PaymentCurrencyAmount('EUR', '75.00');
        $instrument = new PaymentCredentialInstrument(
            'MasterCard •••• 5678',
            'https://example.com/mc-icon.png'
        );
        $additionalData = new CollectedClientAdditionalPaymentData(
            'store.com',
            'https://top.example.com',
            'Online Store',
            'https://store.example.com',
            $total,
            $instrument
        );

        // When
        $paymentData = new CollectedClientPaymentData($additionalData);

        // Then
        static::assertSame($additionalData, $paymentData->payment);
    }

    #[Test]
    public function collectedClientPaymentDataPaymentPropertyIsReadonly(): void
    {
        // Given
        $total = PaymentCurrencyAmount::create('GBP', '200.00');
        $instrument = PaymentCredentialInstrument::create('Card', 'https://example.com/icon.png');
        $additionalData = CollectedClientAdditionalPaymentData::create(
            'example.com',
            'https://top.example.com',
            'Payee',
            'https://payee.example.com',
            $total,
            $instrument
        );
        $paymentData = CollectedClientPaymentData::create($additionalData);

        // Then
        $reflection = new ReflectionClass($paymentData);
        static::assertTrue($reflection->getProperty('payment')->isReadOnly());
    }
}
