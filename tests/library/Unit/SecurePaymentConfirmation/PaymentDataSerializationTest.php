<?php

declare(strict_types=1);

namespace Webauthn\Tests\Unit\SecurePaymentConfirmation;

use const JSON_THROW_ON_ERROR;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Webauthn\SecurePaymentConfirmation\CollectedClientAdditionalPaymentData;
use Webauthn\SecurePaymentConfirmation\CollectedClientPaymentData;
use Webauthn\SecurePaymentConfirmation\PaymentCredentialInstrument;
use Webauthn\SecurePaymentConfirmation\PaymentCurrencyAmount;
use Webauthn\Tests\AbstractTestCase;

/**
 * @internal
 */
final class PaymentDataSerializationTest extends AbstractTestCase
{
    #[Test]
    public function paymentCurrencyAmountCanBeSerializedAndDeserialized(): void
    {
        // Given
        $amount = PaymentCurrencyAmount::create('USD', '99.99');

        // When
        $json = $this->getSerializer()
            ->serialize(
                $amount,
                'json',
                [
                    JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        $deserialized = $this->getSerializer()
            ->deserialize(
                $json,
                PaymentCurrencyAmount::class,
                'json',
                [
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        // Then
        static::assertJsonStringEqualsJsonString('{"currency":"USD","value":"99.99"}', $json);
        static::assertEquals($amount, $deserialized);
    }

    #[Test]
    public function paymentCredentialInstrumentCanBeSerializedAndDeserialized(): void
    {
        // Given
        $instrument = PaymentCredentialInstrument::create(
            'Visa •••• 1234',
            'https://example.com/visa-icon.png',
            true
        );

        // When
        $json = $this->getSerializer()
            ->serialize(
                $instrument,
                'json',
                [
                    JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        $deserialized = $this->getSerializer()
            ->deserialize(
                $json,
                PaymentCredentialInstrument::class,
                'json',
                [
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        // Then
        static::assertJsonStringEqualsJsonString(
            '{"displayName":"Visa •••• 1234","icon":"https://example.com/visa-icon.png","iconMustBeShown":true}',
            $json
        );
        static::assertEquals($instrument, $deserialized);
    }

    #[Test]
    public function collectedClientAdditionalPaymentDataCanBeSerializedAndDeserialized(): void
    {
        // Given
        $total = PaymentCurrencyAmount::create('USD', '150.00');
        $instrument = PaymentCredentialInstrument::create(
            'MasterCard •••• 5678',
            'https://example.com/mc-icon.png',
            false
        );
        $paymentData = CollectedClientAdditionalPaymentData::create(
            'example.com',
            'https://merchant.example.com',
            'Merchant Store',
            'https://merchant.example.com',
            $total,
            $instrument
        );

        // When
        $json = $this->getSerializer()
            ->serialize(
                $paymentData,
                'json',
                [
                    JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        $deserialized = $this->getSerializer()
            ->deserialize(
                $json,
                CollectedClientAdditionalPaymentData::class,
                'json',
                [
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        // Then
        static::assertJsonStringEqualsJsonString(
            '{
                "rpId": "example.com",
                "topOrigin": "https://merchant.example.com",
                "payeeName": "Merchant Store",
                "payeeOrigin": "https://merchant.example.com",
                "total": {
                    "currency": "USD",
                    "value": "150.00"
                },
                "instrument": {
                    "displayName": "MasterCard •••• 5678",
                    "icon": "https://example.com/mc-icon.png",
                    "iconMustBeShown": false
                }
            }',
            $json
        );
        static::assertEquals($paymentData, $deserialized);
    }

    #[Test]
    public function collectedClientPaymentDataCanBeSerializedAndDeserialized(): void
    {
        // Given
        $total = PaymentCurrencyAmount::create('EUR', '75.50');
        $instrument = PaymentCredentialInstrument::create(
            'Amex •••• 9012',
            'https://example.com/amex-icon.png'
        );
        $additionalData = CollectedClientAdditionalPaymentData::create(
            'store.com',
            'https://top.example.com',
            'Online Store',
            'https://store.example.com',
            $total,
            $instrument
        );
        $paymentData = CollectedClientPaymentData::create($additionalData);

        // When
        $json = $this->getSerializer()
            ->serialize(
                $paymentData,
                'json',
                [
                    JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        $deserialized = $this->getSerializer()
            ->deserialize(
                $json,
                CollectedClientPaymentData::class,
                'json',
                [
                    AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                    AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
                ]
            );

        // Then
        static::assertJsonStringEqualsJsonString(
            '{
                "payment": {
                    "rpId": "store.com",
                    "topOrigin": "https://top.example.com",
                    "payeeName": "Online Store",
                    "payeeOrigin": "https://store.example.com",
                    "total": {
                        "currency": "EUR",
                        "value": "75.50"
                    },
                    "instrument": {
                        "displayName": "Amex •••• 9012",
                        "icon": "https://example.com/amex-icon.png",
                        "iconMustBeShown": true
                    }
                }
            }',
            $json
        );
        static::assertEquals($paymentData, $deserialized);
    }
}
