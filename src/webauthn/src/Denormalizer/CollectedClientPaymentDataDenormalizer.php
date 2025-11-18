<?php

declare(strict_types=1);

namespace Webauthn\Denormalizer;

use function assert;
use function is_array;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\CollectedClientPaymentData;

final class CollectedClientPaymentDataDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface, NormalizerInterface
{
    use DenormalizerAwareTrait;

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        assert(is_array($data));

        $payment = $this->denormalizer->denormalize(
            $data['payment'],
            CollectedClientAdditionalPaymentData::class,
            $format,
            $context
        );
        assert($payment instanceof CollectedClientAdditionalPaymentData);

        return new CollectedClientPaymentData(payment: $payment);
    }

    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return $type === CollectedClientPaymentData::class;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            CollectedClientPaymentData::class => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array
    {
        assert($object instanceof CollectedClientPaymentData);
        return [
            'payment' => [
                'rpId' => $object->payment->rpId,
                'topOrigin' => $object->payment->topOrigin,
                'payeeName' => $object->payment->payeeName,
                'payeeOrigin' => $object->payment->payeeOrigin,
                'total' => [
                    'currency' => $object->payment->total->currency,
                    'value' => $object->payment->total->value,
                ],
                'instrument' => [
                    'displayName' => $object->payment->instrument->displayName,
                    'icon' => $object->payment->instrument->icon,
                    'iconMustBeShown' => $object->payment->instrument->iconMustBeShown,
                ],
            ],
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CollectedClientPaymentData;
    }
}
