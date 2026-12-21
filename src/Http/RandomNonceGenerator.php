<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

/**
 * Paysera'nın izin verdiği yazdırılabilir ASCII alt kümesinden nonce üretir.
 * Tırnak ve ters eğik çizgi bilinçli olarak dışarıda bırakılır.
 */
final class RandomNonceGenerator implements NonceGenerator
{
    private const ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    public function __construct(private readonly int $length = 32)
    {
    }

    public function generate(): string
    {
        $alphabetLength = strlen(self::ALPHABET);
        $nonce = '';
        for ($i = 0; $i < $this->length; $i++) {
            $nonce .= self::ALPHABET[random_int(0, $alphabetLength - 1)];
        }

        return $nonce;
    }
}
