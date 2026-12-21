<?php

declare(strict_types=1);

namespace Kikko\Paysera\Tests\Docs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class LlmsCoverageTest extends TestCase
{
    public function test_every_src_class_is_named_in_llms_full(): void
    {
        $root = dirname(__DIR__, 2);
        $doc = file_get_contents($root . '/llms-full.txt');
        self::assertIsString($doc);
        self::assertStringContainsString('Kikko\\Paysera\\PayseraClient', $doc);

        $found = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $contents = file_get_contents($file->getPathname());
            self::assertIsString($contents);
            if (!preg_match('/^namespace ([^;]+);/m', $contents, $namespace)) {
                continue;
            }
            if (!preg_match('/^(?:final |abstract |readonly )*(?:class|interface|enum|trait) (\w+)/m', $contents, $type)) {
                continue;
            }
            $class = $namespace[1] . '\\' . $type[1];
            self::assertStringContainsString($class, $doc, $class);
            $found++;
        }

        self::assertGreaterThan(40, $found);
    }
}
