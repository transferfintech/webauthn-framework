<?php

declare(strict_types=1);

namespace Webauthn\AuthenticationExtensions;

use function is_array;
use Webauthn\Exception\AuthenticatorResponseVerificationException;

final readonly class PaymentExtensionOutputChecker implements ExtensionOutputChecker
{
    public function __construct(
        private ?string $expectedPayeeName = null,
        private ?string $expectedPayeeOrigin = null,
        private ?string $expectedRpId = null
    ) {
    }

    public function check(AuthenticationExtensions $inputs, AuthenticationExtensions $outputs): void
    {
        // Check if payment extension was requested
        if (! $inputs->has('payment')) {
            return;
        }

        // Verify payment extension is present in outputs
        if (! $outputs->has('payment')) {
            throw AuthenticatorResponseVerificationException::create(
                'The payment extension was requested but not returned in the response.'
            );
        }

        $outputExtension = $outputs->get('payment');
        $paymentData = $outputExtension->value;

        // Validate payment data structure
        if (! is_array($paymentData)) {
            throw AuthenticatorResponseVerificationException::create('Invalid payment extension output format.');
        }

        // Validate required fields
        $this->validateRequiredFields($paymentData);

        // Validate against expected values if provided
        if ($this->expectedPayeeName !== null) {
            $this->validatePayeeName($paymentData);
        }

        if ($this->expectedPayeeOrigin !== null) {
            $this->validatePayeeOrigin($paymentData);
        }

        if ($this->expectedRpId !== null) {
            $this->validateRpId($paymentData);
        }
    }

    private function validateRequiredFields(array $paymentData): void
    {
        if (! isset($paymentData['payment'])) {
            throw AuthenticatorResponseVerificationException::create(
                'Missing payment data in payment extension output.'
            );
        }

        $payment = $paymentData['payment'];

        if (! is_array($payment)) {
            throw AuthenticatorResponseVerificationException::create(
                'Invalid payment data structure in payment extension output.'
            );
        }

        // Validate required fields in CollectedClientAdditionalPaymentData
        $requiredFields = ['rpId', 'topOrigin', 'total', 'instrument'];
        foreach ($requiredFields as $field) {
            if (! isset($payment[$field])) {
                throw AuthenticatorResponseVerificationException::create(
                    "Missing required field '{$field}' in payment data."
                );
            }
        }

        // Validate at least one of payeeName or payeeOrigin is present
        if (empty($payment['payeeName']) && empty($payment['payeeOrigin'])) {
            throw AuthenticatorResponseVerificationException::create(
                'At least one of payeeName or payeeOrigin must be present in payment data.'
            );
        }

        // Validate total structure
        if (! is_array($payment['total']) || ! isset($payment['total']['currency'], $payment['total']['value'])) {
            throw AuthenticatorResponseVerificationException::create('Invalid total structure in payment data.');
        }

        // Validate instrument structure
        if (! is_array(
            $payment['instrument']
        ) || ! isset($payment['instrument']['displayName'], $payment['instrument']['icon'])) {
            throw AuthenticatorResponseVerificationException::create(
                'Invalid instrument structure in payment data.'
            );
        }
    }

    private function validatePayeeName(array $paymentData): void
    {
        $actualPayeeName = $paymentData['payment']['payeeName'] ?? '';

        if ($actualPayeeName !== $this->expectedPayeeName) {
            throw AuthenticatorResponseVerificationException::create(
                "Payment payee name mismatch. Expected '{$this->expectedPayeeName}', got '{$actualPayeeName}'."
            );
        }
    }

    private function validatePayeeOrigin(array $paymentData): void
    {
        $actualPayeeOrigin = $paymentData['payment']['payeeOrigin'] ?? '';

        if ($actualPayeeOrigin !== $this->expectedPayeeOrigin) {
            throw AuthenticatorResponseVerificationException::create(
                "Payment payee origin mismatch. Expected '{$this->expectedPayeeOrigin}', got '{$actualPayeeOrigin}'."
            );
        }
    }

    private function validateRpId(array $paymentData): void
    {
        $actualRpId = $paymentData['payment']['rpId'];

        if ($actualRpId !== $this->expectedRpId) {
            throw AuthenticatorResponseVerificationException::create(
                "Payment RP ID mismatch. Expected '{$this->expectedRpId}', got '{$actualRpId}'."
            );
        }
    }
}
