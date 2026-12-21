<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Exception\SignatureVerificationException;
use Kikko\Paysera\Exception\ValidationException;

/**
 * Callback `data`, `ss1`, `ss2` ve 1.9 `ss3` alanlarını doğrular.
 *
 * Varsayılan: ss2 zorunludur. ss3 geldiyse o da doğrulanır.
 * ss1, parola verildiyse ve alanda varsa ayrıca doğrulanır.
 * Hiç imza yoksa veri proje parolasıyla AES-256-GCM kabul edilir (proje şifrelemesi açıksa).
 * allowSs1Fallback true ise ss2 yokken yalnızca ss1 kabul edilir; üretimde kapalı tutun.
 */
final class CallbackParser
{
    public function __construct(
        private readonly PublicKeyProvider $publicKeys,
        private readonly ?string $password = null,
        private readonly ?string $expectedProjectId = null,
        private readonly bool $requireSs2 = true,
        private readonly bool $allowSs1Fallback = false,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    public function parse(array $query): CallbackData
    {
        $data = $query['data'] ?? null;
        if (!is_string($data) || $data === '') {
            throw new SignatureVerificationException('Callback içinde data yok.');
        }

        $ss1 = $this->stringOrNull($query['ss1'] ?? null);
        $ss2 = $this->stringOrNull($query['ss2'] ?? null);
        $ss3 = $this->stringOrNull($query['ss3'] ?? null);
        $signed = $ss1 !== null || $ss2 !== null || $ss3 !== null;

        if ($signed) {
            $this->verifySignatures($data, $ss1, $ss2, $ss3);
            $parameters = Codec::parseQuery(Codec::decode($data));
        } else {
            if ($this->password === null || $this->password === '') {
                throw new SignatureVerificationException('İmzasız callback için proje parolası gerekli (AES-256-GCM).');
            }
            $parameters = Codec::parseQuery(Codec::decryptGcm(Codec::decode($data), $this->password));
        }

        if (!isset($parameters['projectid']) || $parameters['projectid'] === '') {
            throw new ValidationException('Callback projectid içermiyor.');
        }
        if ($this->expectedProjectId !== null && (string) $parameters['projectid'] !== (string) $this->expectedProjectId) {
            throw new ValidationException(sprintf(
                'Callback projectid uyuşmuyor. Gelen: %s, beklenen: %s.',
                $parameters['projectid'],
                $this->expectedProjectId
            ));
        }

        return new CallbackData($parameters);
    }

    private function verifySignatures(string $data, ?string $ss1, ?string $ss2, ?string $ss3): void
    {
        if ($ss2 !== null) {
            Rsa::verify($data, $ss2, $this->publicKeys->get(), OPENSSL_ALGO_SHA1);
        } elseif ($this->requireSs2 && !$this->allowSs1Fallback) {
            throw new SignatureVerificationException('ss2 eksik. Callback siparişi ss2 olmadan onaylanmamalı.');
        } elseif ($ss1 === null) {
            throw new SignatureVerificationException('Ne ss2 ne ss1 var.');
        }

        if ($ss3 !== null) {
            Rsa::verify($data, $ss3, $this->publicKeys->get(), OPENSSL_ALGO_SHA256);
        }

        if ($ss1 !== null) {
            if ($this->password === null || $this->password === '') {
                if ($ss2 === null) {
                    throw new SignatureVerificationException('ss1 doğrulaması için proje parolası gerekli.');
                }

                return;
            }
            $expected = Codec::signSs1($data, $this->password);
            if (!hash_equals($expected, strtolower($ss1))) {
                throw new SignatureVerificationException('ss1 imzası doğrulanamadı.');
            }
        } elseif ($ss2 === null) {
            throw new SignatureVerificationException('Doğrulanacak imza yok.');
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
