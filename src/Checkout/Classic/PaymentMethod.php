<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

/**
 * Checkout Classic ödeme yöntemi XML kaydı.
 *
 * @phpstan-type AttributeMap array<string, string>
 */
final class PaymentMethod
{
    /**
     * @param array<string, string> $attributes
     */
    public function __construct(
        public readonly string $countryCode,
        public readonly string $countryTitle,
        public readonly string $key,
        public readonly string $title,
        public readonly ?string $logoUrl,
        public readonly ?string $minAmount,
        public readonly ?string $maxAmount,
        public readonly ?string $currency,
        public readonly array $attributes,
    ) {
    }
}
