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
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;

final class CollectedClientAdditionalPaymentDataDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface, NormalizerInterface
{
    use DenormalizerAwareTrait;

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        assert(is_array($data));

        $total = $this->denormalizer->denormalize($data['total'], PaymentCurrencyAmount::class, $format, $context);
        assert($total instanceof PaymentCurrencyAmount);

        $instrument = $this->denormalizer->denormalize(
            $data['instrument'],
            PaymentCredentialInstrument::class,
            $format,
            $context
        );
        assert($instrument instanceof PaymentCredentialInstrument);

        return new CollectedClientAdditionalPaymentData(
            rpId: $data['rpId'],
            topOrigin: $data['topOrigin'],
            payeeName: $data['payeeName'] ?? '',
            payeeOrigin: $data['payeeOrigin'] ?? '',
            total: $total,
            instrument: $instrument
        );
    }

    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return $type === CollectedClientAdditionalPaymentData::class;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            CollectedClientAdditionalPaymentData::class => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array
    {
        assert($object instanceof CollectedClientAdditionalPaymentData);
        return [
            'rpId' => $object->rpId,
            'topOrigin' => $object->topOrigin,
            'payeeName' => $object->payeeName,
            'payeeOrigin' => $object->payeeOrigin,
            'total' => [
                'currency' => $object->total->currency,
                'value' => $object->total->value,
            ],
            'instrument' => [
                'displayName' => $object->instrument->displayName,
                'icon' => $object->instrument->icon,
                'iconMustBeShown' => $object->instrument->iconMustBeShown,
            ],
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CollectedClientAdditionalPaymentData;
    }
}
