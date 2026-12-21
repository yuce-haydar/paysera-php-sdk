<?php

declare(strict_types=1);

namespace Kikko\Paysera\Notification;

use Kikko\Paysera\Checkout\Classic\CallbackResponse;
use Kikko\Paysera\Checkout\Classic\Codec;
use Kikko\Paysera\Checkout\Classic\PublicKeyProvider;
use Kikko\Paysera\Checkout\Classic\Rsa;
use Kikko\Paysera\Exception\SignatureVerificationException;

/**
 * Hesap bildirim webhook'u.
 *
 * POST alanları: data (base64url, içinde URL-encoded olay) ve sign (base64url RSA-SHA1).
 * İmza, çözülmemiş data dizisinin üzerindedir.
 * Açık anahtar: https://www.paysera.com/download/public.key
 * Yanıt "OK" ile başlamalıdır. İşlemi statement_id ile idempotent yapın.
 */
final class AccountNotificationParser
{
    public function __construct(private readonly PublicKeyProvider $publicKeys)
    {
    }

    /**
     * @param array<string, mixed> $request
     */
    public function parse(array $request): AccountNotification
    {
        $data = $request['data'] ?? null;
        $sign = $request['sign'] ?? null;
        if (!is_string($data) || $data === '' || !is_string($sign) || $sign === '') {
            throw new SignatureVerificationException('Bildirim data ve sign içermeli.');
        }

        Rsa::verify($data, $sign, $this->publicKeys->get(), OPENSSL_ALGO_SHA1);
        $parameters = Codec::parseQuery(Codec::decode($data));

        return new AccountNotification($parameters);
    }

    public function ok(): string
    {
        return CallbackResponse::ok();
    }
}
