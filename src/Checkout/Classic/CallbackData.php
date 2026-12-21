<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Support\Money;

/**
 * Doğrulanmış Checkout Classic callback alanları.
 *
 * 1.6–1.8: `amount` ve `currency` minor birimdedir (kuruş). `payamount` / `paycurrency` ödeyenin ödediğidir.
 * 1.9: `request_amount` / `request_currency` ve `pay_amount` / `pay_currency` ana birimdedir ("125.4").
 * Bilinmeyen anahtarlar `all()` içindedir; Paysera yeni alan eklediğinde kaybolmazlar.
 */
final class CallbackData
{
    /**
     * @param array<string, string> $parameters
     */
    public function __construct(private readonly array $parameters)
    {
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->parameters;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->parameters[$key] ?? $default;
    }

    public function projectId(): ?string
    {
        return $this->get('projectid');
    }

    public function orderId(): ?string
    {
        return $this->get('orderid');
    }

    public function version(): ?string
    {
        return $this->get('version');
    }

    public function status(): ?PaymentStatus
    {
        $raw = $this->get('status');
        if ($raw === null || !preg_match('/^\d+$/', $raw)) {
            return null;
        }

        return PaymentStatus::tryFrom((int) $raw);
    }

    public function rawStatus(): ?string
    {
        return $this->get('status');
    }

    public function isTest(): bool
    {
        return $this->get('test') === '1';
    }

    public function payment(): ?string
    {
        return $this->get('payment');
    }

    public function country(): ?string
    {
        return $this->get('country');
    }

    public function language(): ?string
    {
        return $this->get('lang');
    }

    public function requestId(): ?string
    {
        return $this->get('requestid');
    }

    public function name(): ?string
    {
        return $this->get('name');
    }

    public function surname(): ?string
    {
        return $this->get('surename') ?? $this->get('surname');
    }

    public function email(): ?string
    {
        return $this->get('p_email');
    }

    public function payText(): ?string
    {
        return $this->get('paytext');
    }

    /**
     * Sipariş tutarını minor birimde döndürür.
     * 1.9 `request_amount` ana birimden çevrilir. Eski sürümde `amount` zaten minor birimdedir.
     */
    public function orderAmountMinor(?string $currency = null): ?int
    {
        if ($this->isSpecification19()) {
            $major = $this->get('request_amount');
            if ($major === null || $major === '') {
                return $this->legacyAmount('amount');
            }
            $code = $currency ?? $this->get('request_currency') ?? $this->get('currency') ?? 'EUR';

            return Money::fromDecimal($this->normalizeDecimal($major), $code);
        }

        return $this->legacyAmount('amount');
    }

    /**
     * Ödeyenin ödediği tutar, minor birim. Kur çevrimi sonrası değer olabilir; sipariş tutarıyla karıştırmayın.
     */
    public function paidAmountMinor(?string $currency = null): ?int
    {
        if ($this->isSpecification19()) {
            $major = $this->get('pay_amount');
            if ($major === null || $major === '') {
                return $this->legacyAmount('payamount');
            }
            $code = $currency ?? $this->get('pay_currency') ?? $this->get('paycurrency') ?? 'EUR';

            return Money::fromDecimal($this->normalizeDecimal($major), $code);
        }

        return $this->legacyAmount('payamount');
    }

    public function orderCurrency(): ?string
    {
        if ($this->isSpecification19()) {
            return $this->get('request_currency') ?? $this->get('currency');
        }

        return $this->get('currency') ?? $this->get('request_currency');
    }

    public function isSpecification19(): bool
    {
        $version = $this->version();
        if ($version !== null && str_starts_with($version, '1.9')) {
            return true;
        }

        return $this->get('request_amount') !== null && $this->get('amount') === null;
    }

    /**
     * Sipariş kimliği, tutar, para birimi ve test bayrağı kendi kaydınızla uyuşuyor mu.
     * status kontrolü yapmaz.
     */
    public function matches(string $orderId, int $amountMinor, string $currency, bool $test = false): bool
    {
        if ($this->orderId() !== $orderId) {
            return false;
        }
        if ($this->isTest() !== $test) {
            return false;
        }
        $callbackCurrency = $this->orderCurrency();
        if ($callbackCurrency === null || strtoupper($callbackCurrency) !== strtoupper($currency)) {
            return false;
        }
        $callbackAmount = $this->orderAmountMinor($currency);

        return $callbackAmount === $amountMinor;
    }

    /**
     * status=1 ve matches(). Yalnızca bu true ise siparişi ödenmiş yapın.
     */
    public function confirmsPayment(string $orderId, int $amountMinor, string $currency, bool $test = false): bool
    {
        return $this->status() === PaymentStatus::Paid
            && $this->matches($orderId, $amountMinor, $currency, $test);
    }

    private function legacyAmount(string $key): ?int
    {
        $raw = $this->get($key);
        if ($raw === null || $raw === '' || !preg_match('/^\d+$/', $raw)) {
            return null;
        }

        return (int) $raw;
    }

    private function normalizeDecimal(string $amount): string
    {
        $amount = str_replace(',', '.', trim($amount));
        if (!preg_match('/^\d+(\.\d+)?$/', $amount)) {
            return '0';
        }

        return $amount;
    }
}
