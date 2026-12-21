<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Http;

use GuzzleHttp\Psr7\HttpFactory;
use Kikko\Paysera\Http\MacAuthenticator;
use Kikko\Paysera\Http\MacCredentials;
use PHPUnit\Framework\TestCase;

final class MacAuthenticatorTest extends TestCase
{
    public function test_signs_the_documented_normalized_string(): void
    {
        $authenticator = new MacAuthenticator(
            new MacCredentials('wkVd93h2uS', 'secret-mac-key'),
            new FixedClock(1343811600),
            new FixedNonce('nQnNaSNyubfPErjRO55yaaEYo9YZfKHN'),
        );
        $request = (new HttpFactory())->createRequest(
            'GET',
            'https://wallet.paysera.com/transfer/rest/v1/transfers/10145'
        );

        $signed = $authenticator->authenticate($request);
        $header = $signed->getHeaderLine('Authorization');

        self::assertSame(
            'MAC id="wkVd93h2uS", ts="1343811600", nonce="nQnNaSNyubfPErjRO55yaaEYo9YZfKHN", mac="2yxFKAZtINmEccuE/FKCCpolWIFiOC6y8ImYC3Eq3qM="',
            $header
        );
        self::assertStringNotContainsString('ext=', $header);
    }

    public function test_post_body_hash_is_url_encoded_in_ext(): void
    {
        $authenticator = new MacAuthenticator(
            new MacCredentials('client', 'secret-mac-key', projectId: '55'),
            new FixedClock(1343811600),
            new FixedNonce('nonce'),
        );
        $body = '{"amount":"10.00"}';
        $request = (new HttpFactory())
            ->createRequest('POST', 'https://wallet.paysera.com/transfer/rest/v1/transfers')
            ->withBody((new HttpFactory())->createStream($body));

        $signed = $authenticator->authenticate($request);
        $hash = base64_encode(hash('sha256', $body, true));
        $header = $signed->getHeaderLine('Authorization');

        self::assertStringContainsString('ext="body_hash=' . urlencode($hash) . '&project_id=55"', $header);
        self::assertSame($body, (string) $signed->getBody());
    }

    public function test_empty_body_hash_matches_the_published_empty_digest(): void
    {
        self::assertSame(
            '47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=',
            base64_encode(hash('sha256', '', true))
        );
    }
}
