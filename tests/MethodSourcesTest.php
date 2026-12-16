<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests;

use PHPUnit\Framework\TestCase;

/** The fakes and the stub are only as good as their sources, so each method in them needs one. */
final class MethodSourcesTest extends TestCase
{
    /** @dataProvider filesThatImitateRedcap */
    public function testEveryImitatedMethodHasASourceInTheResearch(string $file): void
    {
        $research = self::read('docs/research/redcap-platform.md');
        self::assertSame(1, preg_match('/^## 12\. .*?(?=^## )/ms', $research, $section));
        // A row of a table there: the call, then its source as a link.
        preg_match_all('/^\| `(\w+)\([^|]*\|.*\]\[[\w-]+\]/m', $section[0], $sourced);

        preg_match_all('/function (\w+)\(/', self::read($file), $imitated);
        self::assertNotSame([], $imitated[1]);
        self::assertSame([], array_values(array_diff($imitated[1], $sourced[1])), 'Methods without a source');
    }

    /** @return array<string, array{string}> */
    public function filesThatImitateRedcap(): array
    {
        return [
            'stub for Psalm' => ['stubs/external-modules.phpstub'],
            'fake framework' => ['tests/support/external-modules.php'],
            'fake REDCap class' => ['tests/support/redcap.php'],
        ];
    }

    private static function read(string $file): string
    {
        return (string) file_get_contents(__DIR__ . "/../$file");
    }
}
