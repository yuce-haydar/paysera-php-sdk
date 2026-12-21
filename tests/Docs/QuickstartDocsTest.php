<?php

declare(strict_types=1);

namespace PayseraSdk\Tests\Docs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class QuickstartDocsTest extends TestCase
{
    public function test_public_docs_point_at_the_github_repository(): void
    {
        $root = dirname(__DIR__, 2);
        $url = 'https://github.com/yuce-haydar/paysera-php-sdk';
        $retiredHost = 'origin.' . 'cursor.com';
        foreach ([
            'README.md',
            'AGENTS.md',
            'llms.txt',
            'llms-full.txt',
            'docs/30-dakikada-odeme-alma.md',
            'composer.json',
        ] as $path) {
            $contents = file_get_contents($root . '/' . $path);
            self::assertIsString($contents, $path);
            self::assertStringContainsString($url, $contents, $path);
            self::assertStringNotContainsString($retiredHost, $contents, $path);
        }

        $composer = file_get_contents($root . '/composer.json');
        self::assertIsString($composer);
        self::assertStringContainsString('"name": "paysera-sdk/paysera-php"', $composer);
        self::assertStringContainsString('"homepage": "https://github.com/yuce-haydar/paysera-php-sdk"', $composer);
    }

    public function test_agents_can_find_the_drop_in_examples(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['README.md', 'AGENTS.md', 'llms.txt', 'llms-full.txt'] as $path) {
            $contents = file_get_contents($root . '/' . $path);
            self::assertIsString($contents, $path);
            self::assertStringContainsString('examples/plain-php', $contents, $path);
            self::assertStringContainsString('examples/laravel', $contents, $path);
            self::assertStringContainsString('docs/30-dakikada-odeme-alma.md', $contents, $path);
        }
    }

    public function test_examples_declare_the_callback_contract(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['examples/plain-php/.env.example', 'examples/laravel/.env.example'] as $path) {
            $env = file_get_contents($root . '/' . $path);
            self::assertIsString($env, $path);
            self::assertStringContainsString('PAYSERA_PROJECT_ID', $env, $path);
            self::assertStringContainsString('PAYSERA_SIGN_PASSWORD', $env, $path);
            self::assertStringContainsString('PAYSERA_TEST_MODE=true', $env, $path);
            self::assertStringContainsString('APP_URL', $env, $path);
        }

        $callback = file_get_contents($root . '/examples/plain-php/callback.php');
        self::assertIsString($callback);
        self::assertStringContainsString('confirmsPayment', $callback);
        self::assertStringContainsString('paysera_mark_paid_once', $callback);
        self::assertStringContainsString('paysera_ok', $callback);

        $controller = file_get_contents($root . '/examples/laravel/PayseraPaymentController.php');
        self::assertIsString($controller);
        self::assertStringContainsString('parseCallback', $controller);
        self::assertStringContainsString('confirmsPayment', $controller);
        self::assertStringContainsString('Cache::add', $controller);
        self::assertStringContainsString('startCheckout', $controller);
        self::assertStringContainsString('CallbackResponse::ok()', $controller);

        $csrf = file_get_contents($root . '/examples/laravel/csrf-exemption-snippet.php');
        self::assertIsString($csrf);
        self::assertStringContainsString('bootstrap/app.php', $csrf);
        self::assertStringContainsString('validateCsrfTokens', $csrf);
        self::assertStringContainsString('VerifyCsrfToken', $csrf);

        $routes = file_get_contents($root . '/examples/laravel/routes.php');
        self::assertIsString($routes);
        self::assertStringContainsString('paysera.callback', $routes);
        self::assertStringContainsString('419', $routes);
    }

    public function test_tracked_text_does_not_point_at_the_old_vcs_host(): void
    {
        $root = dirname(__DIR__, 2);
        $retiredHost = 'origin.' . 'cursor.com';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        $checked = 0;
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            if (str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)
                || str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)
                || str_contains($path, DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR)
            ) {
                continue;
            }
            $extension = $file->getExtension();
            if (!in_array($extension, ['php', 'md', 'txt', 'json', 'yml', 'yaml', 'neon', 'xml', 'dist', 'example'], true)) {
                continue;
            }
            $contents = file_get_contents($path);
            self::assertIsString($contents);
            self::assertStringNotContainsString($retiredHost, $contents, $path);
            $checked++;
        }

        self::assertGreaterThan(40, $checked);
    }
}
