<?php

declare(strict_types=1);

namespace Webauthn\Tests\Unit\SecurePaymentConfirmation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;

/**
 * @internal
 */
final class PaymentCredentialInstrumentTest extends TestCase
{
    #[Test]
    public function paymentCredentialInstrumentCanBeCreated(): void
    {
        // Given & When
        $instrument = PaymentCredentialInstrument::create(
            'Visa •••• 1234',
            'https://example.com/visa-icon.png'
        );

        // Then
        static::assertSame('Visa •••• 1234', $instrument->displayName);
        static::assertSame('https://example.com/visa-icon.png', $instrument->icon);
        static::assertTrue($instrument->iconMustBeShown);
    }

    #[Test]
    public function paymentCredentialInstrumentCanBeCreatedWithCustomIconMustBeShown(): void
    {
        // Given & When
        $instrument = PaymentCredentialInstrument::create(
            'MasterCard •••• 5678',
            'https://example.com/mc-icon.png',
            false
        );

        // Then
        static::assertSame('MasterCard •••• 5678', $instrument->displayName);
        static::assertSame('https://example.com/mc-icon.png', $instrument->icon);
        static::assertFalse($instrument->iconMustBeShown);
    }

    #[Test]
    public function paymentCredentialInstrumentCanBeCreatedWithConstructor(): void
    {
        // Given & When
        $instrument = new PaymentCredentialInstrument(
            'Amex •••• 9012',
            'https://example.com/amex-icon.png'
        );

        // Then
        static::assertSame('Amex •••• 9012', $instrument->displayName);
        static::assertSame('https://example.com/amex-icon.png', $instrument->icon);
        static::assertTrue($instrument->iconMustBeShown);
    }

    #[Test]
    public function paymentCredentialInstrumentPropertiesAreReadonly(): void
    {
        // Given
        $instrument = PaymentCredentialInstrument::create('Card', 'https://example.com/icon.png');

        // Then
        $reflection = new ReflectionClass($instrument);
        static::assertTrue($reflection->getProperty('displayName')->isReadOnly());
        static::assertTrue($reflection->getProperty('icon')->isReadOnly());
        static::assertTrue($reflection->getProperty('iconMustBeShown')->isReadOnly());
    }
}
