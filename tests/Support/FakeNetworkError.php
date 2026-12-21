<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Support;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

final class FakeNetworkError extends RuntimeException implements ClientExceptionInterface
{
}
