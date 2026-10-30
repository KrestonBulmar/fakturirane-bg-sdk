<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Tests;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Keeps the README examples in step with examples/usage.php, which PHPStan analyses.
 */
final class ReadmeTest extends TestCase
{
    /**
     * @return Generator<int, array{string}>
     */
    public static function readmeBlocks(): Generator
    {
        preg_match_all('/^```php\n(.*?)^```/ms', self::read('README.md'), $matches);

        foreach ($matches[1] as $block) {
            yield [$block];
        }
    }

    public function testTheReadmeHasPhpExamples(): void
    {
        self::assertGreaterThanOrEqual(10, count(iterator_to_array(self::readmeBlocks(), false)));
    }

    #[DataProvider('readmeBlocks')]
    public function testEveryReadmeExampleIsAnalysed(string $block): void
    {
        self::assertStringContainsString(self::normalize($block), self::normalize(self::read('examples/usage.php')));
    }

    private static function read(string $path): string
    {
        $contents = file_get_contents(dirname(__DIR__) . '/' . $path);
        self::assertIsString($contents);

        return $contents;
    }

    private static function normalize(string $code): string
    {
        $lines = array_filter(
            array_map('trim', explode("\n", $code)),
            static fn (string $line): bool => $line !== '',
        );

        return implode("\n", $lines);
    }
}
