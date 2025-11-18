<?php

declare(strict_types=1);

namespace Webauthn\Tests\Unit\SecurePaymentConfirmation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webauthn\AuthenticationExtensions\AuthenticationExtension;
use Webauthn\AuthenticationExtensions\AuthenticationExtensions;
use Webauthn\AuthenticationExtensions\PaymentExtensionOutputChecker;
use Webauthn\Exception\AuthenticatorResponseVerificationException;

/**
 * @internal
 */
final class PaymentExtensionOutputCheckerTest extends TestCase
{
    #[Test]
    public function paymentExtensionNotRequestedShouldPass(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker();
        $inputs = new AuthenticationExtensions([]);
        $outputs = new AuthenticationExtensions([]);

        // When & Then
        $checker->check($inputs, $outputs);
        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function paymentExtensionRequestedButNotReturnedShouldFail(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker();
        $inputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'isPayment' => true,
            ]),
        ]);
        $outputs = new AuthenticationExtensions([]);

        // Then
        $this->expectException(AuthenticatorResponseVerificationException::class);
        $this->expectExceptionMessage('The payment extension was requested but not returned in the response.');

        // When
        $checker->check($inputs, $outputs);
    }

    #[Test]
    public function validPaymentExtensionOutputShouldPass(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker();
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

        // When & Then
        $checker->check($inputs, $outputs);
        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function missingRequiredFieldsShouldFail(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker();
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
                    // Missing total and instrument
                ],
            ]),
        ]);

        // Then
        $this->expectException(AuthenticatorResponseVerificationException::class);

        // When
        $checker->check($inputs, $outputs);
    }

    #[Test]
    public function payeeNameMismatchShouldFail(): void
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
                        'displayName' => 'Visa •••• 1234',
                        'icon' => 'https://example.com/visa-icon.png',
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
    public function payeeOriginMismatchShouldFail(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker(expectedPayeeOrigin: 'https://expected.com');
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
                    'payeeName' => 'Store',
                    'payeeOrigin' => 'https://different.com',
                    'total' => [
                        'currency' => 'USD',
                        'value' => '99.99',
                    ],
                    'instrument' => [
                        'displayName' => 'Visa •••• 1234',
                        'icon' => 'https://example.com/visa-icon.png',
                    ],
                ],
            ]),
        ]);

        // Then
        $this->expectException(AuthenticatorResponseVerificationException::class);
        $this->expectExceptionMessage('Payment payee origin mismatch');

        // When
        $checker->check($inputs, $outputs);
    }

    #[Test]
    public function rpIdMismatchShouldFail(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker(expectedRpId: 'expected.com');
        $inputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'isPayment' => true,
            ]),
        ]);
        $outputs = new AuthenticationExtensions([
            AuthenticationExtension::create('payment', [
                'payment' => [
                    'rpId' => 'different.com',
                    'topOrigin' => 'https://merchant.example.com',
                    'payeeName' => 'Store',
                    'payeeOrigin' => 'https://merchant.example.com',
                    'total' => [
                        'currency' => 'USD',
                        'value' => '99.99',
                    ],
                    'instrument' => [
                        'displayName' => 'Visa •••• 1234',
                        'icon' => 'https://example.com/visa-icon.png',
                    ],
                ],
            ]),
        ]);

        // Then
        $this->expectException(AuthenticatorResponseVerificationException::class);
        $this->expectExceptionMessage('Payment RP ID mismatch');

        // When
        $checker->check($inputs, $outputs);
    }

    #[Test]
    public function atLeastPayeeNameOrOriginRequired(): void
    {
        // Given
        $checker = new PaymentExtensionOutputChecker();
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
                    'payeeName' => '',
                    'payeeOrigin' => '',
                    'total' => [
                        'currency' => 'USD',
                        'value' => '99.99',
                    ],
                    'instrument' => [
                        'displayName' => 'Visa •••• 1234',
                        'icon' => 'https://example.com/visa-icon.png',
                    ],
                ],
            ]),
        ]);

        // Then
        $this->expectException(AuthenticatorResponseVerificationException::class);
        $this->expectExceptionMessage('At least one of payeeName or payeeOrigin must be present');

        // When
        $checker->check($inputs, $outputs);
    }
}
