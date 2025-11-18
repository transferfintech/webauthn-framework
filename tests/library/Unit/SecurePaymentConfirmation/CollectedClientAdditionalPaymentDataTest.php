<?php

declare(strict_types=1);

namespace Webauthn\Tests\Unit\SecurePaymentConfirmation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;

/**
 * @internal
 */
final class CollectedClientAdditionalPaymentDataTest extends TestCase
{
    #[Test]
    public function collectedClientAdditionalPaymentDataCanBeCreated(): void
    {
        // Given
        $total = PaymentCurrencyAmount::create('USD', '99.99');
        $instrument = PaymentCredentialInstrument::create(
            'Visa •••• 1234',
            'https://example.com/visa-icon.png'
        );

        // When
        $paymentData = CollectedClientAdditionalPaymentData::create(
            'example.com',
            'https://merchant.example.com',
            'Merchant Store',
            'https://merchant.example.com',
            $total,
            $instrument
        );

        // Then
        static::assertSame('example.com', $paymentData->rpId);
        static::assertSame('https://merchant.example.com', $paymentData->topOrigin);
        static::assertSame('Merchant Store', $paymentData->payeeName);
        static::assertSame('https://merchant.example.com', $paymentData->payeeOrigin);
        static::assertSame($total, $paymentData->total);
        static::assertSame($instrument, $paymentData->instrument);
    }

    #[Test]
    public function collectedClientAdditionalPaymentDataCanBeCreatedWithConstructor(): void
    {
        // Given
        $total = new PaymentCurrencyAmount('EUR', '50.00');
        $instrument = new PaymentCredentialInstrument(
            'MasterCard •••• 5678',
            'https://example.com/mc-icon.png'
        );

        // When
        $paymentData = new CollectedClientAdditionalPaymentData(
            'store.com',
            'https://top.example.com',
            'Online Store',
            'https://store.example.com',
            $total,
            $instrument
        );

        // Then
        static::assertSame('store.com', $paymentData->rpId);
        static::assertSame('https://top.example.com', $paymentData->topOrigin);
        static::assertSame('Online Store', $paymentData->payeeName);
        static::assertSame('https://store.example.com', $paymentData->payeeOrigin);
        static::assertSame($total, $paymentData->total);
        static::assertSame($instrument, $paymentData->instrument);
    }

    #[Test]
    public function collectedClientAdditionalPaymentDataPropertiesAreReadonly(): void
    {
        // Given
        $total = PaymentCurrencyAmount::create('GBP', '100.00');
        $instrument = PaymentCredentialInstrument::create('Card', 'https://example.com/icon.png');
        $paymentData = CollectedClientAdditionalPaymentData::create(
            'example.com',
            'https://top.example.com',
            'Payee',
            'https://payee.example.com',
            $total,
            $instrument
        );

        // Then
        $reflection = new ReflectionClass($paymentData);
        static::assertTrue($reflection->getProperty('rpId')->isReadOnly());
        static::assertTrue($reflection->getProperty('topOrigin')->isReadOnly());
        static::assertTrue($reflection->getProperty('payeeName')->isReadOnly());
        static::assertTrue($reflection->getProperty('payeeOrigin')->isReadOnly());
        static::assertTrue($reflection->getProperty('total')->isReadOnly());
        static::assertTrue($reflection->getProperty('instrument')->isReadOnly());
    }
}
