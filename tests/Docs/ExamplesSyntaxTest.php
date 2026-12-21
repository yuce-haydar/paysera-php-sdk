<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Docs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ExamplesSyntaxTest extends TestCase
{
    public function test_example_php_files_pass_php_lint(): void
    {
        $root = dirname(__DIR__, 2) . '/examples';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        $checked = 0;
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $output = [];
            $code = 0;
            exec('php -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $code);
            self::assertSame(0, $code, $file->getPathname() . "\n" . implode("\n", $output));
            $checked++;
        }

        self::assertGreaterThanOrEqual(8, $checked);
    }
}
