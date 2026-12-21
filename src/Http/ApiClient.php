<?php

declare(strict_types=1);

namespace Kikko\Paysera\Http;

/**
 * Modül istemcilerinin ortak tabanı. `request()` belgelenmemiş veya yeni yollar için kaçış kapağıdır.
 */
abstract class ApiClient
{
    public function __construct(
        protected readonly Transport $transport,
        protected readonly string $baseUrl,
        protected readonly ?RequestAuthenticator $authenticator = null,
    ) {
    }

    /**
     * Göreli yol Paysera'nın yayımladığı yol olmalıdır. Bu metot yol uydurmaz.
     *
     * @param array<string, mixed> $options Transport::send seçenekleri
     * @return array<mixed>
     */
    public function request(string $method, string $path, array $options = []): array
    {
        return $this->transport->send($method, $this->url($path), $options, $this->authenticator);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function requestRaw(string $method, string $path, array $options = []): string
    {
        return $this->transport->sendRaw($method, $this->url($path), $options, $this->authenticator);
    }

    protected function url(string $path): string
    {
        if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
            return $path;
        }

        return rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
    }
}
