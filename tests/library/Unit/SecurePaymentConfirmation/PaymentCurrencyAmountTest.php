<?php

declare(strict_types=1);

namespace Webauthn\Tests\Unit\SecurePaymentConfirmation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;

/**
 * @internal
 */
final class PaymentCurrencyAmountTest extends TestCase
{
    #[Test]
    public function paymentCurrencyAmountCanBeCreated(): void
    {
        // Given & When
        $amount = PaymentCurrencyAmount::create('USD', '10.00');

        // Then
        static::assertSame('USD', $amount->currency);
        static::assertSame('10.00', $amount->value);
    }

    #[Test]
    public function paymentCurrencyAmountCanBeCreatedWithConstructor(): void
    {
        // Given & When
        $amount = new PaymentCurrencyAmount('EUR', '25.50');

        // Then
        static::assertSame('EUR', $amount->currency);
        static::assertSame('25.50', $amount->value);
    }

    #[Test]
    public function paymentCurrencyAmountPropertiesAreReadonly(): void
    {
        // Given
        $amount = PaymentCurrencyAmount::create('GBP', '100.00');

        // Then
        $reflection = new ReflectionClass($amount);
        static::assertTrue($reflection->getProperty('currency')->isReadOnly());
        static::assertTrue($reflection->getProperty('value')->isReadOnly());
    }
}
