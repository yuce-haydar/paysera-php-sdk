<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Exception\ValidationException;
use Kikko\Paysera\Http\Transport;

/**
 * Checkout Classic (WebToPay).
 *
 * Ödeme adresi: https://www.paysera.com/pay/
 * Yöntem listesi: https://www.paysera.com/payment-methods/{projectId}/currency:{currency}/amount:{amount}/language:{language}
 *
 * Ayrı bir sandbox yoktur. test=1, projede "Allow test payments" açıksa üretim sisteminde test ödemesi yapar.
 * Sipariş yalnızca doğrulanmış callback ve status=1 ile onaylanır. accepturl kanıt değildir.
 * Classic için iade API'si yoktur.
 */
final class CheckoutClassicClient
{
    public function __construct(
        private readonly string $projectId,
        private readonly string $signPassword,
        private readonly string $payUrl = 'https://www.paysera.com/pay/',
        private readonly string $paymentMethodsUrl = 'https://www.paysera.com/payment-methods/',
        private readonly string $version = '1.8',
        private readonly bool $test = false,
        private readonly ?Transport $transport = null,
        private readonly ?PublicKeyProvider $publicKeys = null,
        private readonly bool $requireSs2 = true,
        private readonly bool $allowSs1Fallback = false,
    ) {
    }

    public function builder(): PaymentRequestBuilder
    {
        $builder = new PaymentRequestBuilder($this->version);
        if ($this->projectId !== '') {
            $builder->projectId($this->projectId);
        }
        if ($this->test) {
            $builder->test(true);
        }

        return $builder;
    }

    /**
     * @param PaymentRequestBuilder|array<string, scalar|null> $request
     */
    public function paymentRequest(PaymentRequestBuilder|array $request): SignedPaymentRequest
    {
        if ($this->signPassword === '') {
            throw new ValidationException('sign_password yapılandırılmamış. İmzayı istemcide üretmeyin.');
        }

        if (is_array($request)) {
            $builder = $this->builder();
            $this->applyArray($builder, $request);
            $fields = $builder->toArray();
        } else {
            $fields = $request->toArray();
        }

        $encoded = Codec::encode(http_build_query($fields, '', '&'));
        $sign = Codec::signSs1($encoded, $this->signPassword);

        return new SignedPaymentRequest($encoded, $sign, $this->payUrl);
    }

    /**
     * @param array<string, mixed> $query Genelde $_GET veya POST gövdesi
     */
    public function parseCallback(array $query): CallbackData
    {
        $parser = new CallbackParser(
            $this->publicKeys ?? new PublicKeyProvider(transport: $this->transport),
            $this->signPassword !== '' ? $this->signPassword : null,
            $this->projectId !== '' ? $this->projectId : null,
            $this->requireSs2,
            $this->allowSs1Fallback,
        );

        return $parser->parse($query);
    }

    /**
     * Ülke, para birimi ve tutara göre ödeme yöntemleri.
     * amount minor birimdedir ve URL'deki amount segmentine yazılır.
     * country verilirse liste yerelde ülke koduna göre süzülür.
     *
     * @return list<PaymentMethod>
     */
    public function getPaymentMethods(
        ?string $currency = null,
        ?int $amount = null,
        ?string $language = null,
        ?string $country = null,
    ): array {
        if ($this->transport === null) {
            throw new ValidationException('Ödeme yöntemi listesi için HTTP taşıyıcısı gerekli.');
        }
        if ($this->projectId === '') {
            throw new ValidationException('projectid yapılandırılmamış.');
        }

        $url = rtrim($this->paymentMethodsUrl, '/') . '/' . rawurlencode($this->projectId);
        if ($currency !== null && $currency !== '') {
            $url .= '/currency:' . rawurlencode($currency);
        }
        if ($amount !== null) {
            $url .= '/amount:' . $amount;
        }
        if ($language !== null && $language !== '') {
            $url .= '/language:' . rawurlencode($language);
        }

        $xml = $this->transport->sendRaw('GET', $url, [
            'accept' => 'application/xml, text/xml, */*',
        ]);

        return $this->parseMethods($xml, $country);
    }

    /**
     * @param array<string, scalar|null> $fields
     */
    private function applyArray(PaymentRequestBuilder $builder, array $fields): void
    {
        if (isset($fields['amount'])) {
            $amount = $fields['amount'];
            if (is_int($amount) || (is_string($amount) && ctype_digit($amount))) {
                $builder->amount((int) $amount);
            }
            unset($fields['amount']);
        }
        if (array_key_exists('test', $fields)) {
            $builder->test((bool) $fields['test'] && (string) $fields['test'] !== '0');
            unset($fields['test']);
        }
        if (isset($fields['only_payments']) && (is_string($fields['only_payments']) || is_array($fields['only_payments']))) {
            /** @var list<string>|string $only */
            $only = $fields['only_payments'];
            $builder->onlyPayments($only);
            unset($fields['only_payments']);
        }
        if (isset($fields['disallow_payments']) && (is_string($fields['disallow_payments']) || is_array($fields['disallow_payments']))) {
            /** @var list<string>|string $disallow */
            $disallow = $fields['disallow_payments'];
            $builder->disallowPayments($disallow);
            unset($fields['disallow_payments']);
        }
        if (array_key_exists('buyer_consent', $fields)) {
            $builder->buyerConsent((bool) $fields['buyer_consent']);
            unset($fields['buyer_consent']);
        }

        $known = [
            'projectid', 'orderid', 'accepturl', 'cancelurl', 'callbackurl', 'version', 'currency',
            'country', 'lang', 'payment', 'paytext', 'p_email', 'p_firstname', 'p_lastname',
            'p_street', 'p_city', 'p_state', 'p_zip', 'p_countrycode', 'time_limit', 'personcode',
        ];
        $extra = [];
        foreach ($fields as $key => $value) {
            if (!is_string($key) || (!is_scalar($value) && $value !== null)) {
                continue;
            }
            if (!in_array($key, $known, true)) {
                /** @var scalar|null $value */
                $extra[$key] = $value;
                continue;
            }
            if (!is_string($value) && !is_int($value)) {
                continue;
            }
            match ($key) {
                'projectid' => $builder->projectId($value),
                'orderid' => $builder->orderId((string) $value),
                'accepturl' => $builder->acceptUrl((string) $value),
                'cancelurl' => $builder->cancelUrl((string) $value),
                'callbackurl' => $builder->callbackUrl((string) $value),
                'version' => $builder->version((string) $value),
                'currency' => $builder->currency((string) $value),
                'country' => $builder->country((string) $value),
                'lang' => $builder->language((string) $value),
                'payment' => $builder->payment((string) $value),
                'paytext' => $builder->payText((string) $value),
                'p_email' => $builder->email((string) $value),
                'p_firstname' => $builder->firstName((string) $value),
                'p_lastname' => $builder->lastName((string) $value),
                'p_street' => $builder->street((string) $value),
                'p_city' => $builder->city((string) $value),
                'p_state' => $builder->state((string) $value),
                'p_zip' => $builder->zip((string) $value),
                'p_countrycode' => $builder->countryCode((string) $value),
                'time_limit' => $builder->timeLimit((string) $value),
                'personcode' => $builder->personCode((string) $value),
            };
        }
        if ($extra !== []) {
            $builder->extra($extra);
        }
    }

    /**
     * @return list<PaymentMethod>
     */
    private function parseMethods(string $xml, ?string $country): array
    {
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($document === false) {
            throw new ValidationException('Ödeme yöntemi XML yanıtı okunamadı.');
        }

        $countries = $document->xpath('//*[local-name()="country"]');
        if ($countries === false || $countries === null) {
            return [];
        }

        $wanted = $country !== null ? strtoupper($country) : null;
        $methods = [];
        foreach ($countries as $countryNode) {
            $countryCode = strtoupper((string) ($countryNode->attributes()['code'] ?? ''));
            $countryTitle = (string) ($countryNode->attributes()['title'] ?? '');
            if ($wanted !== null && $countryCode !== $wanted) {
                continue;
            }
            $types = $countryNode->xpath('.//*[local-name()="payment_type"]');
            if ($types === false || $types === null) {
                continue;
            }
            foreach ($types as $type) {
                $attributes = [];
                foreach ($type->attributes() ?? [] as $name => $attribute) {
                    $attributes[(string) $name] = (string) $attribute;
                }
                $methods[] = new PaymentMethod(
                    $countryCode,
                    $countryTitle,
                    $attributes['key'] ?? '',
                    $attributes['title'] ?? '',
                    $attributes['logo_url'] ?? null,
                    $attributes['min_amount'] ?? $attributes['min'] ?? null,
                    $attributes['max_amount'] ?? $attributes['max'] ?? null,
                    $attributes['currency'] ?? null,
                    $attributes,
                );
            }
        }

        return $methods;
    }
}
