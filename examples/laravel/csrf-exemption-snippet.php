<?php

declare(strict_types=1);

/**
 * Paysera callback'i CSRF jetonu göndermez. Rota web grubundaysa Laravel 419 döner
 * ve kontrolcü hiç çalışmaz. Bu dosya çalıştırılmaz; iki sürümün kopyalanacak hali buradadır.
 *
 * Tercih: callback rotasını web middleware dışında tanımlayın (routes.php).
 * Yine de web.php içine yapıştırdıysanız aşağıdaki parçayı uygulayın.
 *
 * Laravel 11: bootstrap/app.php
 * Laravel 10: app/Http/Middleware/VerifyCsrfToken.php
 */

$laravel11BootstrapApp = <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // routes/paysera.php web grubunun dışında kalsın.
            require __DIR__.'/../routes/paysera.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'odeme/callback',
            'odeme/modern/webhook',
            'paysera/callback',
        ]);
    })
    ->create();
PHP;

$laravel10VerifyCsrfToken = <<<'PHP'
<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * @var array<int, string>
     */
    protected $except = [
        'odeme/callback',
        'odeme/modern/webhook',
        'paysera/callback',
    ];
}
PHP;

return [
    'laravel11_bootstrap_app' => $laravel11BootstrapApp,
    'laravel10_verify_csrf_token' => $laravel10VerifyCsrfToken,
];
