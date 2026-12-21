<?php

declare(strict_types=1);

namespace Kikko\Paysera\Support;

use Kikko\Paysera\Exception\ValidationException;

/**
 * Para birimi ölçeği.
 *
 * Checkout Classic (1.6–1.8) ve Checkout Modern tutarları minor birimdedir: 1000 = 10.00 EUR.
 * Recurring Billing `price.amount` ana birimde ondalık string ister; bu sınıfın minor dönüşümünü orada kullanmayın.
 */
final class Money
{
    /** @var array<string, int> */
    private const EXPONENTS = [
        'BHD' => 3,
        'IQD' => 3,
        'JOD' => 3,
        'KWD' => 3,
        'LYD' => 3,
        'OMR' => 3,
        'TND' => 3,
        'BIF' => 0,
        'CLP' => 0,
        'DJF' => 0,
        'GNF' => 0,
        'ISK' => 0,
        'JPY' => 0,
        'KMF' => 0,
        'KRW' => 0,
        'PYG' => 0,
        'RWF' => 0,
        'UGX' => 0,
        'UYI' => 0,
        'VND' => 0,
        'VUV' => 0,
        'XAF' => 0,
        'XOF' => 0,
        'XPF' => 0,
    ];

    public static function exponent(string $currency): int
    {
        $code = strtoupper(trim($currency));
        if (!preg_match('/^[A-Z]{3}$/', $code)) {
            throw new ValidationException('Para birimi 3 harfli ISO 4217 kodu olmalı.');
        }

        return self::EXPONENTS[$code] ?? 2;
    }

    /**
     * Ana birimdeki tutarı minor birime çevirir. "10.00" EUR -> 1000.
     * Kayan nokta kullanılmaz.
     */
    public static function fromDecimal(string $amount, string $currency): int
    {
        $amount = trim($amount);
        if ($amount === '' || !preg_match('/^\d+(\.\d+)?$/', $amount)) {
            throw new ValidationException('Tutar negatif olmayan ondalık bir sayı olmalı (ör. "10.00").');
        }

        $exponent = self::exponent($currency);
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        if (strlen($fraction) > $exponent) {
            throw new ValidationException(sprintf(
                '%s için en fazla %d ondalık basamak gönderilebilir.',
                strtoupper($currency),
                $exponent
            ));
        }

        $fraction = str_pad($fraction, $exponent, '0');
        $minor = ltrim($whole . $fraction, '0');
        if ($minor === '') {
            return 0;
        }
        if (strlen($minor) > 18 || (PHP_INT_SIZE < 8 && (int) $minor < 0)) {
            throw new ValidationException('Tutar PHP tamsayı sınırını aşıyor.');
        }

        return (int) $minor;
    }

    /**
     * Minor birimi ana birim stringine çevirir. 1000 EUR -> "10.00".
     */
    public static function toDecimal(int $minor, string $currency): string
    {
        if ($minor < 0) {
            throw new ValidationException('Tutar negatif olamaz.');
        }

        $exponent = self::exponent($currency);
        if ($exponent === 0) {
            return (string) $minor;
        }

        $digits = str_pad((string) $minor, $exponent + 1, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -$exponent);
        $fraction = substr($digits, -$exponent);

        return $whole . '.' . $fraction;
    }
}
