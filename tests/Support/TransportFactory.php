<?php

declare(strict_types=1);

namespace PayseraSdk\Tests\Support;

use GuzzleHttp\Psr7\HttpFactory;
use PayseraSdk\Http\RequestAuthenticator;
use PayseraSdk\Http\Transport;
use PayseraSdk\Http\TransportConfig;

final class TransportFactory
{
    public static function make(
        MockHttpClient $client,
        ?RequestAuthenticator $authenticator = null,
        int $retries = 0,
        int $delayMs = 0,
    ): Transport {
        $factory = new HttpFactory();

        return new Transport(
            $client,
            $factory,
            $factory,
            new TransportConfig(retries: $retries, retryDelayMs: $delayMs),
            $authenticator,
        );
    }
}
