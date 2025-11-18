<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PaymentTransaction;
use App\Repository\PaymentTransactionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Example Payment Service Implementation
 *
 * This service manages payment transactions and integrates with your business logic.
 * Adapt this to your specific payment processing requirements.
 */
class PaymentService implements PaymentServiceInterface
{
    public function __construct(
        private readonly PaymentTransactionRepository $transactionRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Retrieve transaction details from database
     *
     * SECURITY: This is where you fetch the REAL payment data.
     * Never trust amounts/payee information from the client!
     */
    public function getTransaction(string $transactionId): ?PaymentTransaction
    {
        try {
            $transaction = $this->transactionRepository->findOneBy([
                'transactionId' => $transactionId,
                'status' => 'pending', // Only allow pending transactions
            ]);

            if ($transaction === null) {
                $this->logger->warning('Transaction not found', [
                    'transactionId' => $transactionId,
                ]);
                return null;
            }

            // Check if transaction has expired
            if ($transaction->isExpired()) {
                $this->logger->warning('Transaction expired', [
                    'transactionId' => $transactionId,
                    'expiresAt' => $transaction->getExpiresAt(),
                ]);
                return null;
            }

            return $transaction;

        } catch (\Exception $e) {
            $this->logger->error('Error fetching transaction', [
                'transactionId' => $transactionId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Process a confirmed payment
     *
     * Called after successful WebAuthn verification
     */
    public function processPayment(string $transactionId, array $data): bool
    {
        try {
            $transaction = $this->transactionRepository->findOneBy([
                'transactionId' => $transactionId,
            ]);

            if ($transaction === null) {
                $this->logger->error('Cannot process payment: transaction not found', [
                    'transactionId' => $transactionId,
                ]);
                return false;
            }

            // Verify transaction is in correct state
            if ($transaction->getStatus() !== 'pending') {
                $this->logger->warning('Transaction not in pending state', [
                    'transactionId' => $transactionId,
                    'status' => $transaction->getStatus(),
                ]);
                return false;
            }

            // Mark as confirmed
            $transaction->setStatus('confirmed');
            $transaction->setConfirmedAt(new \DateTimeImmutable());
            $transaction->setCredentialId($data['credentialId']);

            $this->entityManager->persist($transaction);
            $this->entityManager->flush();

            $this->logger->info('Payment confirmed', [
                'transactionId' => $transactionId,
                'amount' => $transaction->getAmount(),
                'currency' => $transaction->getCurrency(),
            ]);

            // Here you would integrate with your payment processor
            // Examples:
            // - Stripe: $this->stripeService->capturePayment($transaction);
            // - Bank: $this->bankService->transferFunds($transaction);
            // - Internal: $this->accountService->debitAccount($transaction);

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Error processing payment', [
                'transactionId' => $transactionId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Create a new payment transaction
     *
     * Call this when initiating a payment flow
     */
    public function createTransaction(
        string $userId,
        string $amount,
        string $currency,
        string $payeeName,
        string $payeeOrigin,
        array $metadata = []
    ): PaymentTransaction {
        $transaction = new PaymentTransaction();
        $transaction->setTransactionId($this->generateTransactionId());
        $transaction->setUserId($userId);
        $transaction->setAmount($amount);
        $transaction->setCurrency($currency);
        $transaction->setPayeeName($payeeName);
        $transaction->setPayeeOrigin($payeeOrigin);
        $transaction->setRpId($_ENV['WEBAUTHN_RP_ID'] ?? 'example.com');
        $transaction->setTopOrigin($_ENV['APP_URL'] ?? 'https://example.com');
        $transaction->setStatus('pending');
        $transaction->setCreatedAt(new \DateTimeImmutable());
        $transaction->setExpiresAt(new \DateTimeImmutable('+15 minutes'));
        $transaction->setMetadata($metadata);

        // Set instrument details (e.g., from user's saved payment methods)
        $transaction->setInstrumentDisplayName($metadata['instrumentDisplayName'] ?? 'Default Payment Method');
        $transaction->setInstrumentIcon($metadata['instrumentIcon'] ?? 'https://example.com/icon.png');

        $this->entityManager->persist($transaction);
        $this->entityManager->flush();

        $this->logger->info('Payment transaction created', [
            'transactionId' => $transaction->getTransactionId(),
            'amount' => $amount,
            'currency' => $currency,
        ]);

        return $transaction;
    }

    /**
     * Generate a cryptographically secure transaction ID
     */
    private function generateTransactionId(): string
    {
        return 'txn_' . bin2hex(random_bytes(16));
    }

    /**
     * Cancel a transaction
     */
    public function cancelTransaction(string $transactionId): bool
    {
        try {
            $transaction = $this->transactionRepository->findOneBy([
                'transactionId' => $transactionId,
            ]);

            if ($transaction === null) {
                return false;
            }

            $transaction->setStatus('cancelled');
            $transaction->setCancelledAt(new \DateTimeImmutable());

            $this->entityManager->persist($transaction);
            $this->entityManager->flush();

            $this->logger->info('Payment transaction cancelled', [
                'transactionId' => $transactionId,
            ]);

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Error cancelling transaction', [
                'transactionId' => $transactionId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Get transaction status
     */
    public function getTransactionStatus(string $transactionId): ?string
    {
        $transaction = $this->transactionRepository->findOneBy([
            'transactionId' => $transactionId,
        ]);

        return $transaction?->getStatus();
    }
}

/**
 * Example Doctrine Entity for Payment Transactions
 *
 * Create this entity in your project:
 * php bin/console make:entity PaymentTransaction
 */
#[\Doctrine\ORM\Mapping\Entity]
#[\Doctrine\ORM\Mapping\Table(name: 'payment_transactions')]
class PaymentTransactionEntity
{
    #[\Doctrine\ORM\Mapping\Id]
    #[\Doctrine\ORM\Mapping\GeneratedValue]
    #[\Doctrine\ORM\Mapping\Column]
    private ?int $id = null;

    #[\Doctrine\ORM\Mapping\Column(length: 255, unique: true)]
    private string $transactionId;

    #[\Doctrine\ORM\Mapping\Column(length: 255)]
    private string $userId;

    #[\Doctrine\ORM\Mapping\Column(length: 50)]
    private string $status; // pending, confirmed, cancelled, failed

    #[\Doctrine\ORM\Mapping\Column(length: 20)]
    private string $amount;

    #[\Doctrine\ORM\Mapping\Column(length: 3)]
    private string $currency;

    #[\Doctrine\ORM\Mapping\Column(length: 255)]
    private string $payeeName;

    #[\Doctrine\ORM\Mapping\Column(length: 255)]
    private string $payeeOrigin;

    #[\Doctrine\ORM\Mapping\Column(length: 255)]
    private string $rpId;

    #[\Doctrine\ORM\Mapping\Column(length: 255)]
    private string $topOrigin;

    #[\Doctrine\ORM\Mapping\Column(length: 255)]
    private string $instrumentDisplayName;

    #[\Doctrine\ORM\Mapping\Column(length: 255, nullable: true)]
    private ?string $instrumentIcon = null;

    #[\Doctrine\ORM\Mapping\Column(type: 'json')]
    private array $metadata = [];

    #[\Doctrine\ORM\Mapping\Column(length: 255, nullable: true)]
    private ?string $credentialId = null;

    #[\Doctrine\ORM\Mapping\Column]
    private \DateTimeImmutable $createdAt;

    #[\Doctrine\ORM\Mapping\Column]
    private \DateTimeImmutable $expiresAt;

    #[\Doctrine\ORM\Mapping\Column(nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;

    #[\Doctrine\ORM\Mapping\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    // Getters and setters...

    public function isExpired(): bool
    {
        return $this->expiresAt < new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getTransactionId(): string { return $this->transactionId; }
    public function setTransactionId(string $transactionId): self { $this->transactionId = $transactionId; return $this; }
    public function getUserId(): string { return $this->userId; }
    public function setUserId(string $userId): self { $this->userId = $userId; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getAmount(): string { return $this->amount; }
    public function setAmount(string $amount): self { $this->amount = $amount; return $this; }
    public function getCurrency(): string { return $this->currency; }
    public function setCurrency(string $currency): self { $this->currency = $currency; return $this; }
    public function getPayeeName(): string { return $this->payeeName; }
    public function setPayeeName(string $payeeName): self { $this->payeeName = $payeeName; return $this; }
    public function getPayeeOrigin(): string { return $this->payeeOrigin; }
    public function setPayeeOrigin(string $payeeOrigin): self { $this->payeeOrigin = $payeeOrigin; return $this; }
    public function getRpId(): string { return $this->rpId; }
    public function setRpId(string $rpId): self { $this->rpId = $rpId; return $this; }
    public function getTopOrigin(): string { return $this->topOrigin; }
    public function setTopOrigin(string $topOrigin): self { $this->topOrigin = $topOrigin; return $this; }
    public function getInstrumentDisplayName(): string { return $this->instrumentDisplayName; }
    public function setInstrumentDisplayName(string $name): self { $this->instrumentDisplayName = $name; return $this; }
    public function getInstrumentIcon(): ?string { return $this->instrumentIcon; }
    public function setInstrumentIcon(?string $icon): self { $this->instrumentIcon = $icon; return $this; }
    public function getMetadata(): array { return $this->metadata; }
    public function setMetadata(array $metadata): self { $this->metadata = $metadata; return $this; }
    public function getCredentialId(): ?string { return $this->credentialId; }
    public function setCredentialId(?string $credentialId): self { $this->credentialId = $credentialId; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $createdAt): self { $this->createdAt = $createdAt; return $this; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function setExpiresAt(\DateTimeImmutable $expiresAt): self { $this->expiresAt = $expiresAt; return $this; }
    public function getConfirmedAt(): ?\DateTimeImmutable { return $this->confirmedAt; }
    public function setConfirmedAt(?\DateTimeImmutable $confirmedAt): self { $this->confirmedAt = $confirmedAt; return $this; }
    public function getCancelledAt(): ?\DateTimeImmutable { return $this->cancelledAt; }
    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): self { $this->cancelledAt = $cancelledAt; return $this; }
}
