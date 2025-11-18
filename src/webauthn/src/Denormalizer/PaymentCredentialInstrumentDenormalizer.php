<?php

declare(strict_types=1);

namespace Webauthn\Denormalizer;

use function assert;
use function is_array;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;

final class PaymentCredentialInstrumentDenormalizer implements DenormalizerInterface, NormalizerInterface
{
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        assert(is_array($data));

        return new PaymentCredentialInstrument(
            displayName: $data['displayName'],
            icon: $data['icon'],
            iconMustBeShown: $data['iconMustBeShown'] ?? true
        );
    }

    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return $type === PaymentCredentialInstrument::class;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            PaymentCredentialInstrument::class => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array
    {
        assert($object instanceof PaymentCredentialInstrument);
        return [
            'displayName' => $object->displayName,
            'icon' => $object->icon,
            'iconMustBeShown' => $object->iconMustBeShown,
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof PaymentCredentialInstrument;
    }
}
