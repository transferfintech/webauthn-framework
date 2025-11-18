<?php

declare(strict_types=1);

namespace Webauthn\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Webauthn\AuthenticationExtensions\AuthenticationExtension;
use Webauthn\AuthenticationExtensions\AuthenticationExtensions;
use Webauthn\AuthenticationExtensions\PaymentExtensionOutputChecker;
use Webauthn\Exception\AuthenticatorResponseVerificationException;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\CollectedClientPaymentData;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;
use Webauthn\Tests\AbstractTestCase;

/**
 * @internal
 */
final class SecurePaymentConfirmationTest extends AbstractTestCase
{
    #[Test]
    public function paymentExtensionOutputCheckerValidatesCorrectly(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker(
            expectedPayeeName: 'Merchant Store',
            expectedPayeeOrigin: 'https://merchant.example.com',
            expectedRpId: 'example.com'
        );

        $inputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'isPayment' => true,
            ]),
        ]);

        $outputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'payment' => [
                    'rpId' => 'example.com',
                    'topOrigin' => 'https://merchant.example.com',
                    'payeeName' => 'Merchant Store',
                    'payeeOrigin' => 'https://merchant.example.com',
                    'total' => [
                        'currency' => 'USD',
                        'value' => '99.99',
                    ],
                    'instrument' => [
                        'displayName' => 'Visa •••• 1234',
                        'icon' => 'https://example.com/visa-icon.png',
                        'iconMustBeShown' => true,
                    ],
                ],
            ]),
        ]);

        // When & Then - should not throw
        $checker->check($inputs, $outputs);
        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function paymentExtensionOutputCheckerFailsOnMismatch(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker(expectedPayeeName: 'Expected Store');

        $inputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'isPayment' => true,
            ]),
        ]);

        $outputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'payment' => [
                    'rpId' => 'example.com',
                    'topOrigin' => 'https://merchant.example.com',
                    'payeeName' => 'Different Store',
                    'payeeOrigin' => 'https://merchant.example.com',
                    'total' => [
                        'currency' => 'USD',
                        'value' => '99.99',
                    ],
                    'instrument' => [
                        'displayName' => 'Card',
                        'icon' => 'https://example.com/icon.png',
                    ],
                ],
            ]),
        ]);

        // Then
        $this->expectException(AuthenticatorResponseVerificationException::class);
        $this->expectExceptionMessage('Payment payee name mismatch');

        // When
        $checker->check($inputs, $outputs);
    }

    #[Test]
    public function paymentDataStructuresCanBeCreatedAndSerialized(): void
    {
        // Given
        $amount = PaymentCurrencyAmount::create('EUR', '150.00');
        $instrument = PaymentCredentialInstrument::create(
            'MasterCard •••• 5678',
            'https://example.com/mc-icon.png',
            false
        );
        $additionalData = CollectedClientAdditionalPaymentData::create(
            'example.com',
            'https://merchant.example.com',
            'Merchant Store',
            'https://merchant.example.com',
            $amount,
            $instrument
        );
        $paymentData = CollectedClientPaymentData::create($additionalData);

        // When
        $serialized = $this->getSerializer()
            ->serialize($paymentData, 'json');
        $deserialized = $this->getSerializer()
            ->deserialize($serialized, CollectedClientPaymentData::class, 'json');

        // Then
        static::assertEquals($paymentData, $deserialized);
        static::assertSame('EUR', $deserialized->payment->total->currency);
        static::assertSame('150.00', $deserialized->payment->total->value);
        static::assertSame('MasterCard •••• 5678', $deserialized->payment->instrument->displayName);
        static::assertFalse($deserialized->payment->instrument->iconMustBeShown);
    }

    #[Test]
    public function paymentExtensionCanBeUsedInAuthenticationFlow(): void
    {
        // Given
        $amount = PaymentCurrencyAmount::create('USD', '99.99');
        $instrument = PaymentCredentialInstrument::create(
            'Visa •••• 1234',
            'https://example.com/visa-icon.png'
        );

        // When - Create authentication extensions with payment
        $extensions = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'isPayment' => true,
                'rpId' => 'example.com',
                'topOrigin' => 'https://merchant.example.com',
                'payeeName' => 'Merchant Store',
                'payeeOrigin' => 'https://merchant.example.com',
                'total' => [
                    'currency' => $amount->currency,
                    'value' => $amount->value,
                ],
                'instrument' => [
                    'displayName' => $instrument->displayName,
                    'icon' => $instrument->icon,
                    'iconMustBeShown' => $instrument->iconMustBeShown,
                ],
            ]),
        ]);

        // Then
        static::assertTrue($extensions->has('payment'));
        $paymentExtension = $extensions->get('payment');
        static::assertSame('payment', $paymentExtension->name);
        static::assertIsArray($paymentExtension->value);
        static::assertTrue($paymentExtension->value['isPayment']);
    }

    #[Test]
    public function multipleExtensionsCanCoexistWithPayment(): void
    {
        // Given
        $extensions = new AuthenticationExtensions([
            AuthenticationExtension::create('appid', 'https://example.com'),
            AuthenticationExtension::create('payment', [
                'isPayment' => true,
                'rpId' => 'example.com',
                'topOrigin' => 'https://merchant.example.com',
                'payeeName' => 'Store',
                'payeeOrigin' => 'https://store.com',
                'total' => [
                    'currency' => 'USD',
                    'value' => '50.00',
                ],
                'instrument' => [
                    'displayName' => 'Card',
                    'icon' => 'https://example.com/icon.png',
                ],
            ]),
            AuthenticationExtension::create('credProps', true),
        ]);

        // Then
        static::assertCount(3, $extensions);
        static::assertTrue($extensions->has('appid'));
        static::assertTrue($extensions->has('payment'));
        static::assertTrue($extensions->has('credProps'));
    }
}
