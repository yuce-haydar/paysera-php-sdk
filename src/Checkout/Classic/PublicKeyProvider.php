<?php

declare(strict_types=1);

namespace Kikko\Paysera\Checkout\Classic;

use Kikko\Paysera\Exception\PayseraException;
use Kikko\Paysera\Exception\SignatureVerificationException;
use Kikko\Paysera\Http\Transport;

/**
 * https://www.paysera.com/download/public.key indirir ve isteğe bağlı dosyaya önbellekler.
 * Testte veya kısıtlı ortamda PEM doğrudan verilebilir.
 */
final class PublicKeyProvider
{
    public function __construct(
        private readonly ?string $pem = null,
        private readonly string $url = 'https://www.paysera.com/download/public.key',
        private readonly ?string $cachePath = null,
        private readonly int $ttlSeconds = 86400,
        private readonly ?Transport $transport = null,
    ) {
    }

    public function get(): string
    {
        if ($this->pem !== null && trim($this->pem) !== '') {
            return $this->pem;
        }

        if ($this->cachePath !== null && is_file($this->cachePath)) {
            $age = time() - (int) filemtime($this->cachePath);
            if ($age >= 0 && $age <= $this->ttlSeconds) {
                $cached = file_get_contents($this->cachePath);
                if (is_string($cached) && $this->looksLikeKey($cached)) {
                    return $cached;
                }
            }
        }

        if ($this->transport === null) {
            throw new PayseraException('Paysera açık anahtarı yok. PEM verin veya HTTP taşıyıcısı bağlayın.');
        }

        $downloaded = $this->transport->sendRaw('GET', $this->url, [
            'accept' => 'application/x-pem-file, text/plain, */*',
        ]);
        if (!$this->looksLikeKey($downloaded)) {
            throw new SignatureVerificationException('İndirilen Paysera açık anahtarı PEM biçiminde değil.');
        }
        $this->store($downloaded);

        return $downloaded;
    }

    private function looksLikeKey(string $pem): bool
    {
        return str_contains($pem, 'PUBLIC KEY') || str_contains($pem, 'CERTIFICATE');
    }

    private function store(string $pem): void
    {
        if ($this->cachePath === null) {
            return;
        }
        $directory = dirname($this->cachePath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            return;
        }
        file_put_contents($this->cachePath, $pem, LOCK_EX);
    }
}
