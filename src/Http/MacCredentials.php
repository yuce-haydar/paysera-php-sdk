<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

/**
 * OAuth 2.0 MAC kimlik bilgileri.
 *
 * Transfer, Wallet ve Recurring Billing'de `id` client_id, `key` mac_key'dir.
 * Delivery API'de `id` project_id, `key` sign_password'dur.
 * Bu değerler Paysera tarafından verilir; kendiniz üretmeyin ve koda gömmeyin.
 */
final class MacCredentials
{
    public function __construct(
        public readonly string $id,
        public readonly string $key,
        public readonly string $algorithm = 'hmac-sha-256',
        public readonly ?string $projectId = null,
        public readonly ?string $locationId = null,
    ) {
    }
}
