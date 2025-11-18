<?php

declare(strict_types=1);

namespace App\Webauthn\Handler;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AuthenticationExtensions\AuthenticationExtension;
use Webauthn\Bundle\Security\Handler\RequestOptionsHandler;
use Webauthn\Bundle\Security\Handler\SuccessHandler;
use Webauthn\Bundle\Security\Handler\FailureHandler;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialOptions;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;

/**
 * Custom Options Handler for Payment
 *
 * This handler is called when generating WebAuthn options for payment confirmation.
 * It adds the payment extension with server-validated data.
 */
class PaymentOptionsHandler implements RequestOptionsHandler
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly PaymentServiceInterface $paymentService,
    ) {
    }

    /**
     * Called by the bundle's AssertionRequestController
     * Receives the generated options and can modify them before sending to client
     */
    public function onRequestOptions(
        PublicKeyCredentialRequestOptions $publicKeyCredentialRequestOptions,
        ?PublicKeyCredentialUserEntity $userEntity,
        ?Request $request = null
    ): Response {
        // Note: The bundle's controller has already:
        // 1. Validated the request
        // 2. Generated the challenge
        // 3. Retrieved user credentials
        // 4. Created base options from the profile

        // Now we can access the request to get the transaction ID!
        // This is much better than using session or request stack

        return new JsonResponse(
            $this->serializer->serialize($publicKeyCredentialRequestOptions, 'json'),
            Response::HTTP_OK,
            [],
            true
        );
    }
}

/**
 * Enhanced Payment Options Handler with Transaction Support
 *
 * This version shows how to add the payment extension dynamically
 * based on transaction data from your database.
 */
class PaymentOptionsHandlerWithTransaction implements RequestOptionsHandler
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly PaymentServiceInterface $paymentService,
    ) {
    }

    public function onRequestOptions(
        PublicKeyCredentialRequestOptions $publicKeyCredentialRequestOptions,
        ?PublicKeyCredentialUserEntity $userEntity,
        ?Request $request = null
    ): Response {
        // IMPORTANT: For SECURITY, you should NEVER trust payment data from the client!
        // Instead, use the transaction ID to fetch data from your database:

        // 1. Guard: No request, serialize and return as-is
        if ($request === null) {
            return $this->serializeOptions($publicKeyCredentialRequestOptions);
        }

        // 2. Extract transaction ID from request
        $content = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $transactionId = $content['transactionId'] ?? null;

        // 3. Guard: No transaction ID, return as-is
        if ($transactionId === null) {
            return $this->serializeOptions($publicKeyCredentialRequestOptions);
        }

        // 4. SECURITY: Fetch actual payment details from YOUR database
        $transaction = $this->paymentService->getTransaction($transactionId);

        // 5. Guard: Transaction not found, return as-is
        if ($transaction === null) {
            return $this->serializeOptions($publicKeyCredentialRequestOptions);
        }

        // 6. Build payment extension using typed objects
        $paymentData = CollectedClientAdditionalPaymentData::create(
            $transaction->getRpId(),
            $transaction->getTopOrigin(),
            $transaction->getPayeeName(),
            $transaction->getPayeeOrigin(),
            PaymentCurrencyAmount::create(
                $transaction->getCurrency(),
                $transaction->getAmount()
            ),
            PaymentCredentialInstrument::create(
                $transaction->getInstrumentDisplayName(),
                $transaction->getInstrumentIcon()
            )
        );

        // 7. Add payment extension
        $publicKeyCredentialRequestOptions->extensions[] = AuthenticationExtension::create('payment', $paymentData);

        return $this->serializeOptions($publicKeyCredentialRequestOptions);
    }

    private function serializeOptions(PublicKeyCredentialRequestOptions $options): JsonResponse
    {
        return new JsonResponse(
            $this->serializer->serialize($options, 'json'),
            Response::HTTP_OK,
            [],
            true
        );
    }
}

/**
 * Success Handler for Payment
 *
 * Called when payment confirmation is successful
 */
class PaymentSuccessHandler implements SuccessHandler
{
    public function __construct(
        private readonly PaymentServiceInterface $paymentService,
    ) {
    }

    /**
     * Called by the bundle's AssertionResponseController after successful validation
     *
     * NEW: Now receives the credential, options, and user entity directly!
     */
    public function onSuccess(
        Request $request,
        ?PublicKeyCredential $publicKeyCredential = null,
        ?PublicKeyCredentialOptions $publicKeyCredentialOptions = null,
        ?PublicKeyCredentialUserEntity $userEntity = null
    ): Response {
        // At this point, the bundle has already:
        // 1. Validated the WebAuthn signature
        // 2. Checked the challenge
        // 3. Verified the credential exists and belongs to the user
        // 4. Updated the credential counter

        // Guard: No credential provided
        if ($publicKeyCredential === null) {
            return new JsonResponse([
                'success' => false,
                'error' => 'No credential provided',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Guard: Payment extension not present
        if (!isset($publicKeyCredential->response->clientExtensionResults['payment'])) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Payment extension not present',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Extract transaction ID from request
        $content = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $transactionId = $content['transactionId'] ?? null;

        // Guard: No transaction ID
        if ($transactionId === null) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Transaction ID missing',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Process the payment in your system
        $this->paymentService->processPayment($transactionId, [
            'credentialId' => base64_encode($publicKeyCredential->rawId),
            'userHandle' => $userEntity?->id,
            'userId' => $userEntity?->name,
            'timestamp' => time(),
            'confirmed' => true,
        ]);

        return new JsonResponse([
            'success' => true,
            'message' => 'Payment confirmed successfully',
            'transactionId' => $transactionId,
        ]);
    }
}

/**
 * Failure Handler for Payment
 *
 * Called when payment confirmation fails
 */
class PaymentFailureHandler implements FailureHandler
{
    public function onFailure(Request $request, ?Throwable $exception = null): Response
    {
        // Log the error for security monitoring
        // You might want to inject a logger here

        return new JsonResponse([
            'success' => false,
            'error' => 'Payment confirmation failed',
            'message' => $exception?->getMessage() ?? '',
        ], Response::HTTP_BAD_REQUEST);
    }
}

/**
 * Payment Service Interface
 * Implement this according to your business logic
 */
interface PaymentServiceInterface
{
    /**
     * Retrieve transaction details from database
     */
    public function getTransaction(string $transactionId): ?PaymentTransaction;

    /**
     * Process the confirmed payment
     */
    public function processPayment(string $transactionId, array $data): bool;
}

/**
 * Example Payment Transaction DTO
 */
class PaymentTransaction
{
    public function __construct(
        private readonly string $id,
        private readonly string $rpId,
        private readonly string $topOrigin,
        private readonly string $payeeName,
        private readonly string $payeeOrigin,
        private readonly string $amount,
        private readonly string $currency,
        private readonly string $instrumentDisplayName,
        private readonly string $instrumentIcon,
    ) {
    }

    public function getId(): string { return $this->id; }
    public function getRpId(): string { return $this->rpId; }
    public function getTopOrigin(): string { return $this->topOrigin; }
    public function getPayeeName(): string { return $this->payeeName; }
    public function getPayeeOrigin(): string { return $this->payeeOrigin; }
    public function getAmount(): string { return $this->amount; }
    public function getCurrency(): string { return $this->currency; }
    public function getInstrumentDisplayName(): string { return $this->instrumentDisplayName; }
    public function getInstrumentIcon(): string { return $this->instrumentIcon; }
}
