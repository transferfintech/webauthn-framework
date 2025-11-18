<?php

declare(strict_types=1);

namespace App\Controller;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AuthenticationExtensions\AuthenticationExtension;
use Webauthn\AuthenticationExtensions\AuthenticationExtensions;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;
use Webauthn\Bundle\Repository\PublicKeyCredentialSourceRepositoryInterface;
use Webauthn\Bundle\Repository\PublicKeyCredentialUserEntityRepositoryInterface;
use Webauthn\Bundle\Security\Storage\Item;
use Webauthn\Bundle\Security\Storage\OptionsStorage;
use Webauthn\Bundle\Service\PublicKeyCredentialRequestOptionsFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Example: Standalone Payment Controller using the library directly
 *
 * This approach gives you full control over the payment flow and allows
 * you to customize every aspect of the Secure Payment Confirmation (SPC).
 *
 * SECURITY NOTE: This controller implements server-side validation by:
 * 1. Accepting only a transaction ID from the client
 * 2. Fetching actual payment details from the database
 * 3. Preventing client-side tampering of amounts/payee information
 */
class PaymentController
{
    public function __construct(
        private readonly PublicKeyCredentialRequestOptionsFactory $optionsFactory,
        private readonly OptionsStorage $optionsStorage,
        private readonly PublicKeyCredentialUserEntityRepositoryInterface $userRepository,
        private readonly PublicKeyCredentialSourceRepositoryInterface $credentialRepository,
        private readonly AuthenticatorAssertionResponseValidator $assertionValidator,
        private readonly SerializerInterface $serializer,
        private readonly LoggerInterface $logger,
        // Your payment service to retrieve transaction details
        private readonly PaymentServiceInterface $paymentService,
    ) {
    }

    /**
     * Step 1: Generate WebAuthn options with Payment extension
     *
     * Client sends: { "transactionId": "txn_abc123" }
     * Server returns: PublicKeyCredentialRequestOptions with payment extension
     */
    #[Route('/payment/options', name: 'payment_options', methods: ['POST'])]
    public function options(Request $request): JsonResponse
    {
        try {
            // 1. Extract transaction ID from request
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $transactionId = $data['transactionId'] ?? null;

            if ($transactionId === null) {
                return new JsonResponse(['error' => 'Transaction ID required'], Response::HTTP_BAD_REQUEST);
            }

            // 2. SECURITY: Fetch payment details from YOUR secure database
            //    Never trust payment details from the client!
            $transaction = $this->paymentService->getTransaction($transactionId);

            if ($transaction === null) {
                return new JsonResponse(['error' => 'Transaction not found'], Response::HTTP_NOT_FOUND);
            }

            // 3. Get user entity (the payer)
            $userEntity = $this->userRepository->findOneByUsername($transaction->getPayerUsername());

            if ($userEntity === null) {
                return new JsonResponse(['error' => 'User not found'], Response::HTTP_NOT_FOUND);
            }

            // 4. Get user's registered credentials
            $credentialSources = $this->credentialRepository->findAllForUserEntity($userEntity);
            $allowedCredentials = array_map(
                static fn($source) => PublicKeyCredentialDescriptor::create(
                    $source->type,
                    $source->publicKeyCredentialId
                ),
                $credentialSources
            );

            // 5. Create the Payment extension with server-validated data using typed objects
            $paymentData = CollectedClientAdditionalPaymentData::create(
                rpId: $transaction->getRpId(), // e.g., 'example.com'
                topOrigin: $transaction->getTopOrigin(), // e.g., 'https://example.com'
                payeeName: $transaction->getPayeeName(), // Merchant name
                payeeOrigin: $transaction->getPayeeOrigin(), // Merchant origin
                total: PaymentCurrencyAmount::create(
                    currency: $transaction->getCurrency(), // e.g., 'EUR'
                    value: $transaction->getAmount() // e.g., '99.99'
                ),
                instrument: PaymentCredentialInstrument::create(
                    displayName: $transaction->getInstrumentDisplayName(), // e.g., 'Visa ****1234'
                    icon: $transaction->getInstrumentIcon() // e.g., 'https://bank.example/icon.png'
                )
            );

            // Build the extension (isPayment flag + payment data)
            $paymentExtension = AuthenticationExtension::create('payment', array_merge(
                ['isPayment' => true],
                (array) $paymentData // Cast to array or use serializer
            ));

            $extensions = AuthenticationExtensions::create([$paymentExtension]);

            // 6. Create WebAuthn request options
            $options = $this->optionsFactory->create(
                'default', // or your custom profile name
                $allowedCredentials,
                null, // userVerification (null = use profile default)
                $extensions
            );

            // 7. Store options for later verification
            $this->optionsStorage->store(Item::create($options, $userEntity));

            // 8. Return options to client
            return new JsonResponse(
                $this->serializer->serialize($options, 'json'),
                Response::HTTP_OK,
                [],
                true
            );

        } catch (\Throwable $e) {
            $this->logger->error('Payment options generation failed', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return new JsonResponse([
                'error' => 'Failed to generate payment options',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Step 2: Verify the payment confirmation
     *
     * Client sends: PublicKeyCredential with payment extension output
     * Server validates and processes the payment
     */
    #[Route('/payment/verify', name: 'payment_verify', methods: ['POST'])]
    public function verify(Request $request): JsonResponse
    {
        try {
            // 1. Deserialize the credential response
            $credential = $this->serializer->deserialize(
                $request->getContent(),
                PublicKeyCredential::class,
                'json'
            );

            // 2. Validate that payment extension is present in the response
            if (!isset($credential->response->clientExtensionResults['payment'])) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Payment extension not present in credential response',
                ], Response::HTTP_BAD_REQUEST);
            }

            // 3. Retrieve stored options
            $storedItem = $this->optionsStorage->get();
            $publicKeyCredentialRequestOptions = $storedItem->publicKeyCredentialOptions;

            if (!$publicKeyCredentialRequestOptions instanceof PublicKeyCredentialRequestOptions) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Invalid stored options',
                ], Response::HTTP_BAD_REQUEST);
            }

            // 4. Get credential source
            $credentialSource = $this->credentialRepository->findOneByCredentialId(
                $credential->rawId
            );

            if ($credentialSource === null) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Credential not found',
                ], Response::HTTP_NOT_FOUND);
            }

            // 5. Verify the WebAuthn assertion (includes signature validation)
            $credentialSource = $this->assertionValidator->check(
                $credentialSource,
                $credential->response,
                $publicKeyCredentialRequestOptions,
                $request->getHost(),
                $credentialSource->userHandle
            );

            // 6. Update credential counter (prevents replay attacks)
            $this->credentialRepository->saveCredentialSource($credentialSource);

            // 7. IMPORTANT: Process the payment in your system
            //    At this point, the user has confirmed the payment via WebAuthn
            $paymentExtensionOutput = $credential->response->clientExtensionResults['payment'];

            // Extract transaction ID from request or stored data
            // (You may want to store this in the session/storage)
            $transactionId = $storedItem->userData['transactionId'] ?? null;

            if ($transactionId !== null) {
                $this->paymentService->processPayment($transactionId, [
                    'credentialId' => base64_encode($credential->rawId),
                    'paymentConfirmed' => true,
                    'timestamp' => time(),
                ]);
            }

            // 8. Clear stored options
            $this->optionsStorage->clear();

            return new JsonResponse([
                'success' => true,
                'message' => 'Payment confirmed successfully',
            ]);

        } catch (\Throwable $e) {
            $this->logger->error('Payment verification failed', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return new JsonResponse([
                'success' => false,
                'error' => 'Payment verification failed',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}

/**
 * Interface for your payment service
 * Implement this according to your business logic
 */
interface PaymentServiceInterface
{
    public function getTransaction(string $transactionId): ?PaymentTransaction;
    public function processPayment(string $transactionId, array $data): bool;
}

/**
 * Example Payment Transaction DTO
 */
class PaymentTransaction
{
    public function __construct(
        private readonly string $id,
        private readonly string $payerUsername,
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
    public function getPayerUsername(): string { return $this->payerUsername; }
    public function getRpId(): string { return $this->rpId; }
    public function getTopOrigin(): string { return $this->topOrigin; }
    public function getPayeeName(): string { return $this->payeeName; }
    public function getPayeeOrigin(): string { return $this->payeeOrigin; }
    public function getAmount(): string { return $this->amount; }
    public function getCurrency(): string { return $this->currency; }
    public function getInstrumentDisplayName(): string { return $this->instrumentDisplayName; }
    public function getInstrumentIcon(): string { return $this->instrumentIcon; }
}
