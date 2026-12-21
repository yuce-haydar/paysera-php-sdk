<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

/**
 * Paysera ödeme sayfasına gidecek data + sign çifti.
 */
final class SignedPaymentRequest
{
    public function __construct(
        public readonly string $data,
        public readonly string $sign,
        public readonly string $payUrl,
    ) {
    }

    public function redirectUrl(): string
    {
        $separator = str_contains($this->payUrl, '?') ? '&' : '?';

        return $this->payUrl . $separator . http_build_query([
            'data' => $this->data,
            'sign' => $this->sign,
        ]);
    }

    /**
     * Otomatik gönderilen HTML formu. Parola bu çıktıda yer almaz.
     */
    public function toHtml(string $formId = 'paysera-checkout', bool $autoSubmit = true): string
    {
        $html = '<form id="' . $this->escape($formId) . '" method="post" action="' . $this->escape($this->payUrl) . '">'
            . '<input type="hidden" name="data" value="' . $this->escape($this->data) . '">'
            . '<input type="hidden" name="sign" value="' . $this->escape($this->sign) . '">'
            . '</form>';
        if ($autoSubmit) {
            $html .= '<script>document.getElementById(' . json_encode($formId, JSON_THROW_ON_ERROR) . ').submit();</script>';
        }

        return $html;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
