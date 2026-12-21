<?php

declare(strict_types=1);

/**
 * Paysera yapılandırması.
 *
 * Laravel bu dosyayı config/paysera.php olarak yayımlar ve env() ile okur.
 * Düz PHP'de de yüklenebilir; env() yoksa ortam değişkenine bakılır.
 *
 * sign_password, mac_key, client_secret ve API anahtarlarını koda yazmayın.
 */

$env = static function (string $key, mixed $default = null): mixed {
    if (function_exists('env')) {
        return env($key, $default);
    }

    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return $value;
};

return [
    'checkout' => [
        'classic' => [
            'project_id' => $env('PAYSERA_PROJECT_ID', ''),
            'sign_password' => $env('PAYSERA_SIGN_PASSWORD', ''),
            'pay_url' => $env('PAYSERA_PAY_URL', 'https://www.paysera.com/pay/'),
            'payment_methods_url' => $env('PAYSERA_PAYMENT_METHODS_URL', 'https://www.paysera.com/payment-methods/'),
            'public_key' => $env('PAYSERA_PUBLIC_KEY'),
            'public_key_url' => $env('PAYSERA_PUBLIC_KEY_URL', 'https://www.paysera.com/download/public.key'),
            'public_key_cache' => $env('PAYSERA_PUBLIC_KEY_CACHE'),
            'public_key_ttl' => 86400,
            'version' => $env('PAYSERA_CLASSIC_VERSION', '1.8'),
            'test' => $env('PAYSERA_TEST', $env('PAYSERA_TEST_MODE', false)),
            'require_ss2' => true,
            'allow_ss1_fallback' => false,
        ],
        'modern' => [
            'base_url' => $env('PAYSERA_CHECKOUT_BASE_URL', 'https://api.paysera.com'),
            'client_id' => $env('PAYSERA_CLIENT_ID', ''),
            'client_secret' => $env('PAYSERA_CLIENT_SECRET', ''),
            'token_url' => $env(
                'PAYSERA_TOKEN_URL',
                'https://api.paysera.com/auth/realms/Paysera/protocol/openid-connect/token'
            ),
            'scope' => $env('PAYSERA_OAUTH_SCOPE'),
        ],
    ],

    'mac' => [
        'id' => $env('PAYSERA_MAC_ID', ''),
        'key' => $env('PAYSERA_MAC_KEY', ''),
        'algorithm' => $env('PAYSERA_MAC_ALGORITHM', 'hmac-sha-256'),
        'project_id' => $env('PAYSERA_MAC_PROJECT_ID'),
        'location_id' => $env('PAYSERA_MAC_LOCATION_ID'),
    ],

    'transfer' => [
        'base_url' => $env('PAYSERA_TRANSFER_BASE_URL', 'https://wallet.paysera.com/transfer/rest/v1'),
        'mac_id' => $env('PAYSERA_TRANSFER_MAC_ID'),
        'mac_key' => $env('PAYSERA_TRANSFER_MAC_KEY'),
    ],

    'wallet' => [
        'base_url' => $env('PAYSERA_WALLET_BASE_URL', 'https://wallet.paysera.com/rest/v1'),
        'mac_id' => $env('PAYSERA_WALLET_MAC_ID'),
        'mac_key' => $env('PAYSERA_WALLET_MAC_KEY'),
    ],

    'recurring' => [
        'base_url' => $env('PAYSERA_RECURRING_BASE_URL', 'https://checkout-eu-a.paysera.com/checkout/rest/v1'),
        'notification_base_url' => $env(
            'PAYSERA_RECURRING_NOTIFICATION_BASE_URL',
            'https://checkout-eu-a.paysera.com/notification/rest/v1'
        ),
        'business_id' => $env('PAYSERA_BUSINESS_ID'),
        'mac_id' => $env('PAYSERA_RECURRING_MAC_ID'),
        'mac_key' => $env('PAYSERA_RECURRING_MAC_KEY'),
    ],

    'delivery' => [
        'base_url' => $env('PAYSERA_DELIVERY_BASE_URL', 'https://delivery-api.paysera.com/rest/v1'),
        'project_id' => $env('PAYSERA_DELIVERY_PROJECT_ID'),
        'sign_password' => $env('PAYSERA_DELIVERY_SIGN_PASSWORD'),
    ],

    'pos' => [
        'base_url' => $env('PAYSERA_POS_BASE_URL', 'https://pos.paysera.com/eapi/v1'),
        'token' => $env('PAYSERA_POS_TOKEN', ''),
    ],

    'lightsms' => [
        'base_url' => $env('LIGHTSMS_BASE_URL', 'https://www.lightsms.com/external/get/'),
        'login' => $env('LIGHTSMS_LOGIN', ''),
        'api_key' => $env('LIGHTSMS_API_KEY', ''),
    ],

    'open_banking' => [
        'base_url' => $env(
            'PAYSERA_OPEN_BANKING_BASE_URL',
            'https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1'
        ),
        'cert_path' => $env('PAYSERA_QWAC_CERT'),
        'cert_passphrase' => $env('PAYSERA_QWAC_CERT_PASSPHRASE'),
        'key_path' => $env('PAYSERA_QWAC_KEY'),
        'key_passphrase' => $env('PAYSERA_QWAC_KEY_PASSPHRASE'),
        'access_token' => $env('PAYSERA_OPEN_BANKING_TOKEN'),
    ],

    'notification' => [
        'public_key' => $env('PAYSERA_NOTIFICATION_PUBLIC_KEY'),
        'public_key_url' => $env('PAYSERA_PUBLIC_KEY_URL', 'https://www.paysera.com/download/public.key'),
        'public_key_cache' => $env('PAYSERA_PUBLIC_KEY_CACHE'),
    ],

    'http' => [
        'timeout' => 30,
        'connect_timeout' => 10,
        'retries' => 2,
        'retry_delay_ms' => 200,
        'retry_unsafe' => false,
        'user_agent' => 'kikko-paysera-php/1.0.0',
    ],
];
