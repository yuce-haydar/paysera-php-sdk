<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;

/**
 * Varsayılan Guzzle 7 taşıyıcısı. PSR-18 istemcisi ayrıca verilebilir.
 */
final class GuzzleTransportFactory
{
    public static function create(TransportConfig $config, ?RequestAuthenticator $authenticator = null, ?ClientInterface $http = null): Transport
    {
        $factory = new HttpFactory();

        return new Transport(
            $http ?? self::client($config),
            $factory,
            $factory,
            $config,
            $authenticator,
        );
    }

    public static function client(TransportConfig $config): Client
    {
        $options = [
            'timeout' => $config->timeout,
            'connect_timeout' => $config->connectTimeout,
            'http_errors' => false,
            'headers' => [
                'User-Agent' => $config->userAgent,
            ],
        ];
        if ($config->certPath !== null) {
            $options['cert'] = $config->certPassphrase !== null
                ? [$config->certPath, $config->certPassphrase]
                : $config->certPath;
        }
        if ($config->sslKeyPath !== null) {
            $options['ssl_key'] = $config->sslKeyPassphrase !== null
                ? [$config->sslKeyPath, $config->sslKeyPassphrase]
                : $config->sslKeyPath;
        }

        return new Client($options);
    }
}
