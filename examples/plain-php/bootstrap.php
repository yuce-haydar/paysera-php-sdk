<?php

declare(strict_types=1);

/**
 * Düz PHP örneklerinin ortak kurulumu.
 *
 * .env varsa okunur; kabukta zaten duran değişkenin üzerine yazılmaz.
 * PAYSERA_TEST boşsa PAYSERA_TEST_MODE kopyalanır. Paket config'i PAYSERA_TEST okur.
 */

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
}

paysera_load_env(__DIR__ . '/.env');
paysera_alias_test_mode();
paysera_example_autoload();

function paysera_load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key === '' || getenv($key) !== false) {
            continue;
        }
        $length = strlen($value);
        if ($length >= 2) {
            $quote = $value[0];
            if (($quote === '"' || $quote === "'") && $value[$length - 1] === $quote) {
                $value = substr($value, 1, -1);
            }
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

function paysera_alias_test_mode(): void
{
    $current = getenv('PAYSERA_TEST');
    if ($current !== false && $current !== '') {
        return;
    }
    $mode = getenv('PAYSERA_TEST_MODE');
    if (!is_string($mode) || $mode === '') {
        return;
    }
    putenv('PAYSERA_TEST=' . $mode);
    $_ENV['PAYSERA_TEST'] = $mode;
    $_SERVER['PAYSERA_TEST'] = $mode;
}

function paysera_example_autoload(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $candidates = [
        dirname(__DIR__, 2) . '/vendor/autoload.php',
        dirname(__DIR__, 4) . '/autoload.php',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            require $path;
            $loaded = true;

            return;
        }
    }

    fwrite(STDERR, "Composer autoload bulunamadı. Proje kökünde şu komutları çalıştırın:\n");
    fwrite(STDERR, "composer config repositories.kikko-paysera vcs https://github.com/yuce-haydar/paysera-php-sdk\n");
    fwrite(STDERR, "composer require kikko/paysera-php:dev-main\n");
    exit(1);
}

function paysera_config_path(): string
{
    $candidates = [
        dirname(__DIR__, 2) . '/config/paysera.php',
        dirname(__DIR__, 2) . '/vendor/kikko/paysera-php/config/paysera.php',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }

    throw new RuntimeException('config/paysera.php bulunamadı.');
}

function paysera_example_client(): Kikko\Paysera\PayseraClient
{
    static $client = null;
    if ($client instanceof Kikko\Paysera\PayseraClient) {
        return $client;
    }
    /** @var mixed $config */
    $config = require paysera_config_path();
    if (!is_array($config)) {
        throw new RuntimeException('config/paysera.php dizi döndürmedi.');
    }
    /** @var array<string, mixed> $config */
    $client = Kikko\Paysera\PayseraClient::fromConfig($config);

    return $client;
}

function paysera_bool(mixed $value, bool $default = false): bool
{
    if ($value === null || $value === false || $value === '') {
        return $default;
    }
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

function paysera_test_mode(): bool
{
    $value = $_ENV['PAYSERA_TEST'] ?? $_SERVER['PAYSERA_TEST'] ?? getenv('PAYSERA_TEST');
    if ($value === false || $value === null || $value === '') {
        $value = $_ENV['PAYSERA_TEST_MODE'] ?? $_SERVER['PAYSERA_TEST_MODE'] ?? getenv('PAYSERA_TEST_MODE');
    }

    return paysera_bool($value, false);
}

function paysera_app_url(): string
{
    $url = $_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? getenv('APP_URL');
    if (!is_string($url) || trim($url) === '') {
        throw new RuntimeException('APP_URL boş. .env.example dosyasını .env yapın.');
    }

    return rtrim(trim($url), '/');
}

/**
 * @param callable(array<string, mixed>&): mixed $mutate
 */
function paysera_update_json(string $path, callable $mutate): mixed
{
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('storage dizini oluşturulamadı.');
    }
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('storage dosyası açılamadı.');
    }
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('storage kilidi alınamadı.');
        }
        $raw = stream_get_contents($handle);
        /** @var array<string, mixed> $decoded */
        $decoded = [];
        if (is_string($raw) && trim($raw) !== '') {
            $parsed = json_decode($raw, true);
            if (!is_array($parsed)) {
                throw new RuntimeException('storage JSON bozuk.');
            }
            /** @var array<string, mixed> $parsed */
            $decoded = $parsed;
        }
        $result = $mutate($decoded);
        $encoded = json_encode($decoded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        rewind($handle);
        if (!ftruncate($handle, 0)) {
            throw new RuntimeException('storage dosyası temizlenemedi.');
        }
        if (fwrite($handle, $encoded) === false) {
            throw new RuntimeException('storage dosyası yazılamadı.');
        }
        fflush($handle);

        return $result;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function paysera_remember_order(string $orderId, int $amountMinor, string $currency, bool $test): void
{
    paysera_update_json(__DIR__ . '/storage/orders.json', static function (array &$orders) use ($orderId, $amountMinor, $currency, $test): void {
        $orders[$orderId] = [
            'amount' => $amountMinor,
            'currency' => $currency,
            'test' => $test,
        ];
    });
}

/**
 * @return array{amount: int, currency: string, test: bool}|null
 */
function paysera_expected_order(string $orderId): ?array
{
    /** @var array{amount: int, currency: string, test: bool}|null $found */
    $found = null;
    paysera_update_json(__DIR__ . '/storage/orders.json', static function (array &$orders) use ($orderId, &$found): void {
        if (!isset($orders[$orderId]) || !is_array($orders[$orderId])) {
            return;
        }
        $row = $orders[$orderId];
        $amount = $row['amount'] ?? null;
        $currency = $row['currency'] ?? null;
        if ((!is_int($amount) && !(is_string($amount) && ctype_digit($amount))) || !is_string($currency) || $currency === '') {
            return;
        }
        $found = [
            'amount' => (int) $amount,
            'currency' => $currency,
            'test' => paysera_bool($row['test'] ?? false, false),
        ];
    });

    return $found;
}

/**
 * true: bu orderid ilk kez kapanıyor. false: daha önce kapanmıştı.
 */
function paysera_mark_paid_once(string $orderId): bool
{
    $created = paysera_update_json(__DIR__ . '/storage/paid-orders.json', static function (array &$paid) use ($orderId): bool {
        if (isset($paid[$orderId])) {
            return false;
        }
        $paid[$orderId] = gmdate('c');

        return true;
    });

    return $created === true;
}

function paysera_plain(int $status, string $body, int $exitCode): never
{
    if (PHP_SAPI !== 'cli') {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo $body;
        exit($exitCode);
    }

    fwrite($status >= 400 ? STDERR : STDOUT, $body . PHP_EOL);
    exit($exitCode);
}

function paysera_ok(): never
{
    paysera_plain(200, Kikko\Paysera\Checkout\Classic\CallbackResponse::ok(), 0);
}

function paysera_fail(int $status, string $message): never
{
    paysera_plain($status, $message, 1);
}
