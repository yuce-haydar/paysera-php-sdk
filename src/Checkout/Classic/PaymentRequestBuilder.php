<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Support\Assert;
use Kikko\Paysera\Support\Money;

/**
 * Checkout Classic ödeme isteği.
 *
 * Zorunlu alanlar: projectid, orderid, accepturl, cancelurl, callbackurl, version.
 * amount ve currency resmi özet tabloda zorunludur; bu builder da ikisini ister.
 * amount minor birimdedir (1000 = 10.00 EUR). Ana birim için amountFromDecimal() kullanın.
 */
final class PaymentRequestBuilder
{
    /** @var array<string, scalar|null> */
    private array $fields = [];

    public function __construct(string $defaultVersion = '1.8')
    {
        $this->fields['version'] = $defaultVersion;
    }

    public function projectId(int|string $projectId): self
    {
        $value = Assert::nonEmptyString($projectId, 'projectid');
        if (!preg_match('/^\d{1,11}$/', $value)) {
            throw new ValidationException('projectid en fazla 11 haneli bir sayı olmalı.');
        }
        $this->fields['projectid'] = $value;

        return $this;
    }

    public function orderId(string $orderId): self
    {
        $value = Assert::nonEmptyString($orderId, 'orderid');
        if (mb_strlen($value) > 40) {
            throw new ValidationException('orderid en fazla 40 karakter olabilir.');
        }
        $this->fields['orderid'] = $value;

        return $this;
    }

    /**
     * Minor birim. 10.00 EUR için 1000.
     */
    public function amount(int $amount): self
    {
        if ($amount < 1) {
            throw new ValidationException('amount 1 veya daha büyük minor birim olmalı.');
        }
        $this->fields['amount'] = $amount;

        return $this;
    }

    /**
     * "10.50" EUR -> amount=1050.
     */
    public function amountFromDecimal(string $major, string $currency): self
    {
        $this->currency($currency);

        return $this->amount(Money::fromDecimal($major, $currency));
    }

    public function currency(string $currency): self
    {
        $this->fields['currency'] = Assert::currency($currency);

        return $this;
    }

    public function acceptUrl(string $url): self
    {
        $this->fields['accepturl'] = Assert::httpUrl($url, 'accepturl');

        return $this;
    }

    public function cancelUrl(string $url): self
    {
        $this->fields['cancelurl'] = Assert::httpUrl($url, 'cancelurl');

        return $this;
    }

    public function callbackUrl(string $url): self
    {
        $this->fields['callbackurl'] = Assert::httpUrl($url, 'callbackurl');

        return $this;
    }

    /**
     * "1.8" veya "1.9". 1.9 callback'te ss3 (RSA-SHA256) ve ana birim tutarlar gelir.
     */
    public function version(string $version): self
    {
        $value = Assert::nonEmptyString($version, 'version');
        $this->fields['version'] = $value;

        return $this;
    }

    public function country(string $country): self
    {
        $this->fields['country'] = strtoupper(Assert::nonEmptyString($country, 'country'));

        return $this;
    }

    /**
     * Arayüz dili. Classic istekte ISO 639-2/B (ENG, LIT, RUS...).
     */
    public function language(string $language): self
    {
        $this->fields['lang'] = Assert::nonEmptyString($language, 'lang');

        return $this;
    }

    public function payment(string $payment): self
    {
        $this->fields['payment'] = Assert::nonEmptyString($payment, 'payment');

        return $this;
    }

    public function payText(string $payText): self
    {
        $this->fields['paytext'] = $payText;

        return $this;
    }

    public function email(string $email): self
    {
        $this->fields['p_email'] = Assert::nonEmptyString($email, 'p_email');

        return $this;
    }

    public function firstName(string $name): self
    {
        $this->fields['p_firstname'] = $name;

        return $this;
    }

    public function lastName(string $name): self
    {
        $this->fields['p_lastname'] = $name;

        return $this;
    }

    public function street(string $street): self
    {
        $this->fields['p_street'] = $street;

        return $this;
    }

    public function city(string $city): self
    {
        $this->fields['p_city'] = $city;

        return $this;
    }

    public function state(string $state): self
    {
        $this->fields['p_state'] = $state;

        return $this;
    }

    public function zip(string $zip): self
    {
        $this->fields['p_zip'] = $zip;

        return $this;
    }

    public function countryCode(string $countryCode): self
    {
        $this->fields['p_countrycode'] = strtoupper($countryCode);

        return $this;
    }

    /**
     * true ise test=1 gider. false ise parametre hiç yazılmaz (canlı ödeme).
     */
    public function test(bool $test): self
    {
        if ($test) {
            $this->fields['test'] = 1;
        } else {
            unset($this->fields['test']);
        }

        return $this;
    }

    /**
     * @param list<string>|string $methods
     */
    public function onlyPayments(array|string $methods): self
    {
        $this->fields['only_payments'] = $this->methodList($methods);

        return $this;
    }

    /**
     * @param list<string>|string $methods
     */
    public function disallowPayments(array|string $methods): self
    {
        $this->fields['disallow_payments'] = $this->methodList($methods);

        return $this;
    }

    /**
     * "yyyy-mm-dd HH:MM:SS", Europe/Vilnius. En az 12 dakika, en fazla 3 gün.
     */
    public function timeLimit(string $timeLimit): self
    {
        $this->fields['time_limit'] = Assert::nonEmptyString($timeLimit, 'time_limit');

        return $this;
    }

    public function personCode(string $personCode): self
    {
        $this->fields['personcode'] = Assert::nonEmptyString($personCode, 'personcode');

        return $this;
    }

    /**
     * 1 = PIS onay adımını atlar. Zorunlu metin sizin sayfanızda gösterilmelidir.
     */
    public function buyerConsent(bool $consent): self
    {
        if ($consent) {
            $this->fields['buyer_consent'] = 1;
        } else {
            unset($this->fields['buyer_consent']);
        }

        return $this;
    }

    /**
     * periodic_payments_* alanları. Anahtarlara önek yoksa eklenir.
     *
     * @param array<string, scalar|null> $fields
     */
    public function periodicPayments(array $fields): self
    {
        foreach ($fields as $key => $value) {
            $name = str_starts_with($key, 'periodic_payments_') ? $key : 'periodic_payments_' . $key;
            $this->fields[$name] = $value;
        }

        return $this;
    }

    /**
     * PIS ile başka IBAN'a tahsilat. Anahtarlara beneficiary_ öneki yoksa eklenir.
     *
     * @param array<string, scalar|null> $fields
     */
    public function beneficiary(array $fields): self
    {
        foreach ($fields as $key => $value) {
            $name = str_starts_with($key, 'beneficiary_') ? $key : 'beneficiary_' . $key;
            $this->fields[$name] = $value;
        }

        return $this;
    }

    /**
     * Belgelenmiş ek alanlar veya Paysera'nın sonradan eklediği parametreler.
     *
     * @param array<string, scalar|null> $fields
     */
    public function extra(array $fields): self
    {
        foreach ($fields as $key => $value) {
            if ($key === 'sign_password' || $key === 'sign') {
                throw new ValidationException('sign_password istek parametrelerine yazılamaz.');
            }
            $this->fields[$key] = $value;
        }

        return $this;
    }

    /**
     * @return array<string, scalar>
     */
    public function toArray(): array
    {
        $this->assertRequired();
        $result = [];
        foreach ($this->fields as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_bool($value)) {
                $result[$key] = $value ? 1 : 0;
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private function assertRequired(): void
    {
        foreach (['projectid', 'orderid', 'accepturl', 'cancelurl', 'callbackurl', 'version', 'amount', 'currency'] as $field) {
            if (!isset($this->fields[$field]) || $this->fields[$field] === '') {
                throw new ValidationException($field . ' zorunlu.');
            }
        }
    }

    /**
     * @param list<string>|string $methods
     */
    private function methodList(array|string $methods): string
    {
        if (is_string($methods)) {
            return Assert::nonEmptyString($methods, 'payment');
        }
        $clean = [];
        foreach ($methods as $method) {
            $clean[] = Assert::nonEmptyString($method, 'payment');
        }

        return implode(',', $clean);
    }
}
