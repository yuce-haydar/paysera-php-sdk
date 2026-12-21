<?php

declare(strict_types=1);

namespace Kikko\Paysera;

use Kikko\Paysera\Checkout\Classic\CheckoutClassicClient;
use Kikko\Paysera\Checkout\Classic\PublicKeyProvider;
use Kikko\Paysera\Checkout\Modern\CheckoutModernClient;
use Kikko\Paysera\Delivery\DeliveryClient;
use Kikko\Paysera\Http\BearerAuthenticator;
use Kikko\Paysera\Http\GuzzleTransportFactory;
use Kikko\Paysera\Http\MacAuthenticator;
use Kikko\Paysera\Http\MacCredentials;
use Kikko\Paysera\Http\MissingMacAuthenticator;
use Kikko\Paysera\Http\OAuthAuthenticator;
use Kikko\Paysera\Http\OAuthTokenProvider;
use Kikko\Paysera\Http\RequestAuthenticator;
use Kikko\Paysera\Http\TransportConfig;
use Kikko\Paysera\Notification\AccountNotificationParser;
use Kikko\Paysera\OpenBanking\OpenBankingClient;
use Kikko\Paysera\Pos\PosClient;
use Kikko\Paysera\Recurring\RecurringBillingClient;
use Kikko\Paysera\Sms\LightSmsClient;
use Kikko\Paysera\Transfer\TransferClient;
use Kikko\Paysera\Wallet\WalletClient;

/**
 * Tüm Paysera modüllerine giriş.
 *
 * Modüller ayrı ayrı da kurulabilir. Bu sınıf yapılandırma dizisinden hepsini bağlar.
 * Eksik kimlik bilgisi kurulumda hata vermez; ilgili metot çağrılınca AuthenticationException fırlatılır.
 */
final class PayseraClient
{
    public const VERSION = '1.0.0';

    public function __construct(
        private readonly CheckoutClassicClient $classicClient,
        private readonly CheckoutModernClient $modernClient,
        private readonly TransferClient $transferClient,
        private readonly WalletClient $walletClient,
        private readonly RecurringBillingClient $recurringClient,
        private readonly DeliveryClient $deliveryClient,
        private readonly PosClient $posClient,
        private readonly LightSmsClient $smsClient,
        private readonly OpenBankingClient $openBankingClient,
        private readonly AccountNotificationParser $notificationParser,
    ) {
    }

    /**
     * @param array<string, mixed> $config config/paysera.php ile aynı şekil
     */
    public static function fromConfig(array $config): self
    {
        $http = self::section($config, 'http');
        $transportConfig = TransportConfig::fromArray($http);
        $plain = GuzzleTransportFactory::create($transportConfig);

        $mac = self::section($config, 'mac');
        $macAlgorithm = self::string($mac, 'algorithm', 'hmac-sha-256');
        $macProject = self::nullable($mac, 'project_id');
        $macLocation = self::nullable($mac, 'location_id');

        $classicConfig = self::section(self::section($config, 'checkout'), 'classic');
        $modernConfig = self::section(self::section($config, 'checkout'), 'modern');
        $publicKey = new PublicKeyProvider(
            self::nullable($classicConfig, 'public_key'),
            self::string($classicConfig, 'public_key_url', 'https://www.paysera.com/download/public.key'),
            self::nullable($classicConfig, 'public_key_cache'),
            self::int($classicConfig, 'public_key_ttl', 86400),
            $plain,
        );

        $classic = new CheckoutClassicClient(
            self::string($classicConfig, 'project_id'),
            self::string($classicConfig, 'sign_password'),
            self::string($classicConfig, 'pay_url', 'https://www.paysera.com/pay/'),
            self::string($classicConfig, 'payment_methods_url', 'https://www.paysera.com/payment-methods/'),
            self::string($classicConfig, 'version', '1.8'),
            self::bool($classicConfig, 'test'),
            $plain,
            $publicKey,
            self::bool($classicConfig, 'require_ss2', true),
            self::bool($classicConfig, 'allow_ss1_fallback'),
        );

        $tokenTransport = GuzzleTransportFactory::create($transportConfig);
        $tokens = new OAuthTokenProvider(
            $tokenTransport,
            self::string(
                $modernConfig,
                'token_url',
                'https://api.paysera.com/auth/realms/Paysera/protocol/openid-connect/token'
            ),
            self::string($modernConfig, 'client_id'),
            self::string($modernConfig, 'client_secret'),
            self::nullable($modernConfig, 'scope'),
        );
        $modern = new CheckoutModernClient(
            GuzzleTransportFactory::create($transportConfig),
            self::string($modernConfig, 'base_url', 'https://api.paysera.com'),
            new OAuthAuthenticator($tokens),
            self::string($modernConfig, 'client_secret'),
        );

        $transferConfig = self::section($config, 'transfer');
        $walletConfig = self::section($config, 'wallet');
        $recurringConfig = self::section($config, 'recurring');
        $deliveryConfig = self::section($config, 'delivery');

        $transfers = new TransferClient(
            GuzzleTransportFactory::create($transportConfig),
            self::string($transferConfig, 'base_url', 'https://wallet.paysera.com/transfer/rest/v1'),
            self::macAuthenticator(
                'Transfer',
                self::nullable($transferConfig, 'mac_id') ?? self::nullable($mac, 'id'),
                self::nullable($transferConfig, 'mac_key') ?? self::nullable($mac, 'key'),
                $macAlgorithm,
                $macProject,
                $macLocation,
            ),
        );
        $wallet = new WalletClient(
            GuzzleTransportFactory::create($transportConfig),
            self::string($walletConfig, 'base_url', 'https://wallet.paysera.com/rest/v1'),
            self::macAuthenticator(
                'Wallet',
                self::nullable($walletConfig, 'mac_id') ?? self::nullable($mac, 'id'),
                self::nullable($walletConfig, 'mac_key') ?? self::nullable($mac, 'key'),
                $macAlgorithm,
                $macProject,
                $macLocation,
            ),
        );
        $recurring = new RecurringBillingClient(
            GuzzleTransportFactory::create($transportConfig),
            self::string($recurringConfig, 'base_url', 'https://checkout-eu-a.paysera.com/checkout/rest/v1'),
            self::macAuthenticator(
                'Recurring Billing',
                self::nullable($recurringConfig, 'mac_id') ?? self::nullable($mac, 'id'),
                self::nullable($recurringConfig, 'mac_key') ?? self::nullable($mac, 'key'),
                $macAlgorithm,
                $macProject,
                $macLocation,
            ),
            self::string($recurringConfig, 'notification_base_url', 'https://checkout-eu-a.paysera.com/notification/rest/v1'),
            self::nullable($recurringConfig, 'business_id'),
        );
        $delivery = new DeliveryClient(
            GuzzleTransportFactory::create($transportConfig),
            self::string($deliveryConfig, 'base_url', 'https://delivery-api.paysera.com/rest/v1'),
            self::macAuthenticator(
                'Delivery',
                self::nullable($deliveryConfig, 'project_id') ?? self::nullable($mac, 'id'),
                self::nullable($deliveryConfig, 'sign_password') ?? self::nullable($mac, 'key'),
                $macAlgorithm,
                null,
                null,
            ),
        );

        $posConfig = self::section($config, 'pos');
        $posToken = self::string($posConfig, 'token');
        $pos = new PosClient(
            GuzzleTransportFactory::create(
                $transportConfig,
                $posToken !== ''
                    ? new BearerAuthenticator($posToken)
                    : new MissingMacAuthenticator('POS için Personal Access Token yok (PAYSERA_POS_TOKEN).')
            ),
            self::string($posConfig, 'base_url', 'https://pos.paysera.com/eapi/v1'),
        );

        $smsConfig = self::section($config, 'lightsms');
        $sms = new LightSmsClient(
            $plain,
            self::string($smsConfig, 'base_url', 'https://www.lightsms.com/external/get/'),
            self::string($smsConfig, 'login'),
            self::string($smsConfig, 'api_key'),
        );

        $openBankingConfig = self::section($config, 'open_banking');
        $certPath = self::nullable($openBankingConfig, 'cert_path');
        $openBankingHttp = new TransportConfig(
            timeout: $transportConfig->timeout,
            connectTimeout: $transportConfig->connectTimeout,
            retries: $transportConfig->retries,
            retryDelayMs: $transportConfig->retryDelayMs,
            retryUnsafe: $transportConfig->retryUnsafe,
            userAgent: $transportConfig->userAgent,
            certPath: $certPath,
            certPassphrase: self::nullable($openBankingConfig, 'cert_passphrase'),
            sslKeyPath: self::nullable($openBankingConfig, 'key_path'),
            sslKeyPassphrase: self::nullable($openBankingConfig, 'key_passphrase'),
        );
        $openBanking = new OpenBankingClient(
            GuzzleTransportFactory::create($openBankingHttp),
            self::string($openBankingConfig, 'base_url', 'https://open-banking-api.paysera.com/xs2a/berlin/1.3/v1'),
            $certPath !== null,
            self::nullable($openBankingConfig, 'access_token'),
        );

        $notificationConfig = self::section($config, 'notification');
        $notificationKey = new PublicKeyProvider(
            self::nullable($notificationConfig, 'public_key') ?? self::nullable($classicConfig, 'public_key'),
            self::string(
                $notificationConfig,
                'public_key_url',
                self::string($classicConfig, 'public_key_url', 'https://www.paysera.com/download/public.key')
            ),
            self::nullable($notificationConfig, 'public_key_cache') ?? self::nullable($classicConfig, 'public_key_cache'),
            self::int($classicConfig, 'public_key_ttl', 86400),
            $plain,
        );

        return new self(
            $classic,
            $modern,
            $transfers,
            $wallet,
            $recurring,
            $delivery,
            $pos,
            $sms,
            $openBanking,
            new AccountNotificationParser($notificationKey),
        );
    }

    public function classic(): CheckoutClassicClient
    {
        return $this->classicClient;
    }

    public function modern(): CheckoutModernClient
    {
        return $this->modernClient;
    }

    public function transfers(): TransferClient
    {
        return $this->transferClient;
    }

    public function wallet(): WalletClient
    {
        return $this->walletClient;
    }

    public function recurring(): RecurringBillingClient
    {
        return $this->recurringClient;
    }

    public function delivery(): DeliveryClient
    {
        return $this->deliveryClient;
    }

    public function pos(): PosClient
    {
        return $this->posClient;
    }

    public function sms(): LightSmsClient
    {
        return $this->smsClient;
    }

    public function openBanking(): OpenBankingClient
    {
        return $this->openBankingClient;
    }

    public function notifications(): AccountNotificationParser
    {
        return $this->notificationParser;
    }

    private static function macAuthenticator(
        string $module,
        ?string $id,
        ?string $key,
        string $algorithm,
        ?string $projectId,
        ?string $locationId,
    ): RequestAuthenticator {
        if ($id === null || $id === '' || $key === null || $key === '') {
            return new MissingMacAuthenticator(
                $module . ' için MAC kimlik bilgisi yok. mac.id ve mac.key (Delivery için project_id ve sign_password) yapılandırın.'
            );
        }

        return new MacAuthenticator(new MacCredentials($id, $key, $algorithm, $projectId, $locationId));
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function section(array $config, string $key): array
    {
        $value = $config[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        /** @var array<string, mixed> $value */

        return $value;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function string(array $config, string $key, string $default = ''): string
    {
        $value = $config[$key] ?? $default;
        if (is_string($value) || is_int($value)) {
            return (string) $value;
        }

        return $default;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function nullable(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function bool(array $config, string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $config) || $config[$key] === null || $config[$key] === '') {
            return $default;
        }
        $value = $config[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }

        return $default;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function int(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }
}
