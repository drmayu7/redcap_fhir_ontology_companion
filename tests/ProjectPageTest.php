<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests;

use DOMDocument;
use DOMXPath;
use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;
use PHPUnit\Framework\TestCase;

final class ProjectPageTest extends TestCase
{
    private const SOURCE = ['form' => 'visit', 'annotation' => '', 'choices' => 'FHIR:http://example.org/vs'];

    public function testShowsWhichFieldsAreLinkedToEachSourceField(): void
    {
        $rows = $this->rows([
            'dx' => self::SOURCE,
            'dx_fsn' => self::field('@SCT-TERM-OF="dx" @SCT-TERM-TYPE="FSN" @READONLY'),
            'dx_pt' => self::field('@SCT-TERM-OF="dx" @SCT-TERM-TYPE="PT"'),
            'dx_tag' => self::field('@SCT-SEMTAG-OF="dx"'),
            'dx_version' => self::field('@SCT-VERSION-OF="dx" @HIDDEN'),
            'op' => self::SOURCE,
            'op_version' => self::field('@SCT-VERSION-OF="op"'),
            'note' => self::field('@READONLY'),
        ]);

        self::assertSame(['dx', 'op'], array_keys($rows));
        self::assertSame(
            ['dx_fsn: Term field (FSN)', 'dx_pt: Term field (PT)', 'dx_tag: Semantic tag field', 'dx_version: Version field'],
            $rows['dx']['filled']
        );
        self::assertSame(['op_version: Version field'], $rows['op']['filled']);
        self::assertSame(['OK', 'OK'], array_column($rows, 'status'));
    }

    /** @dataProvider waysToWriteATag */
    public function testReadsATagHoweverItIsWritten(string $annotation, string $shown): void
    {
        $rows = $this->rows([
            'dx' => self::SOURCE,
            'dx_version' => self::field('@SCT-VERSION-OF="dx"'),
            'dx_filled' => self::field($annotation),
        ]);

        self::assertSame(['dx'], array_keys($rows));
        self::assertSame(['dx_version: Version field', "dx_filled: $shown"], $rows['dx']['filled']);
        self::assertSame('OK', $rows['dx']['status']);
    }

    /** @return array<string, array{string, string}> */
    public function waysToWriteATag(): array
    {
        return [
            'double quotes' => ['@SCT-TERM-OF="dx" @SCT-TERM-TYPE="FSN"', 'Term field (FSN)'],
            'single quotes' => ["@SCT-TERM-OF='dx' @SCT-TERM-TYPE='FSN'", 'Term field (FSN)'],
            'spaces around the equals sign' => ['@SCT-TERM-OF = "dx" @SCT-TERM-TYPE  =  \'FSN\'', 'Term field (FSN)'],
            'spaces inside the quotes' => ['@SCT-SEMTAG-OF=" dx "', 'Semantic tag field'],
            'no term type' => ['@SCT-TERM-OF="dx"', 'Term field (PT)'],
            'one tag on each line' => ["@SCT-TERM-TYPE=\"FSN\"\r\n@SCT-TERM-OF=\"dx\"\r\n@READONLY", 'Term field (FSN)'],
            'no space between tags' => ['@READONLY@SCT-TERM-OF="dx"@SCT-TERM-TYPE="FSN"@HIDDEN', 'Term field (FSN)'],
            'lower case' => ['@sct-term-of="dx"', 'Term field (PT)'],
            'next to a longer tag name' => ['@SCT-TERM-OF-X="op" @SCT-TERM-OF="dx" @SCT-TERM-TYPE_2="FSN"', 'Term field (PT)'],
        ];
    }

    /** @dataProvider annotationsWithoutATag */
    public function testIgnoresTextThatIsNotOneOfItsTags(string $annotation): void
    {
        self::assertSame([], $this->rows(['dx' => self::SOURCE, 'other' => self::field($annotation)]));
    }

    /** @return array<string, array{string}> */
    public function annotationsWithoutATag(): array
    {
        return [
            'longer tag name' => ['@SCT-TERM-OF-X="dx"'],
            'longer tag name without a hyphen' => ['@SCT-TERM-OFFICE="dx"'],
            'longer tag name with an underscore' => ["@SCT-VERSION-OF_2='dx'"],
            'longer tag name ending in one of ours' => ['@MY-SCT-TERM-OF="dx"'],
            'tag name without @' => ['SCT-TERM-OF="dx"'],
            'tag quoted inside another tag' => ["@DEFAULT='@SCT-TERM-OF=\"dx\"'"],
        ];
    }

    /**
     * @dataProvider setupMistakes
     * @param array<string, array<string, string>> $fields added to a project where "op" is set up correctly
     * @param array<string, list<string>> $problems by Source field
     */
    public function testReportsAMistakeAndTurnsOffOnlyItsSourceField(array $fields, array $problems): void
    {
        $rows = $this->rows($fields + [
            'dx' => self::SOURCE,
            'op' => self::SOURCE,
            'op_term' => self::field('@SCT-TERM-OF="op"'),
            'op_version' => self::field('@SCT-VERSION-OF="op"'),
        ]);

        self::assertSame('OK', $rows['op']['status']);
        self::assertSame([], $rows['op']['problems']);
        unset($rows['op']);
        self::assertSame($problems, array_map(static fn (array $row): array => $row['problems'], $rows));
        self::assertSame(['Turned off'], array_values(array_unique(array_column($rows, 'status'))));
    }

    /** @return array<string, array{array<string, array<string, string>>, array<string, list<string>>}> */
    public function setupMistakes(): array
    {
        $version = ['dx_version' => self::field('@SCT-VERSION-OF="dx"')];
        $noSourceName = static fn (string $field, string $tag): string =>
            "Problem: $field: $tag doesn't name a Source field. Write it as $tag=\"field_name\".";

        return [
            'missing Source field' => [
                ['dx_term' => self::field('@SCT-TERM-OF="dy"')],
                ['dy' => ['Problem: This project has no field named dy.']],
            ],
            'Source field left blank' => [
                ['dx_term' => self::field('@SCT-TERM-OF=""')],
                ['(none)' => [$noSourceName('dx_term', '@SCT-TERM-OF')]],
            ],
            'tag without a value' => [
                ['dx_version' => self::field('@SCT-VERSION-OF @READONLY')],
                ['(none)' => [$noSourceName('dx_version', '@SCT-VERSION-OF')]],
            ],
            'Source field without quotes' => [
                ['dx_tag' => self::field('@SCT-SEMTAG-OF=dx')],
                ['(none)' => [$noSourceName('dx_tag', '@SCT-SEMTAG-OF')]],
            ],
            'term type without a Source field' => [
                ['dx_term' => self::field('@SCT-TERM-TYPE="FSN"')],
                ['(none)' => ['Problem: dx_term: @SCT-TERM-TYPE needs @SCT-TERM-OF on the same field.']],
            ],
            'different instrument' => [
                $version + ['dx_term' => self::field('@SCT-TERM-OF="dx"', 'summary')],
                ['dx' => ['Problem: dx_term is on the instrument summary, but dx is on visit. They must be on the same one.']],
            ],
            'no Version field' => [
                ['dx_term' => self::field('@SCT-TERM-OF="dx"')],
                ['dx' => ['Problem: dx has no Version field. Add a field with @SCT-VERSION-OF="dx".']],
            ],
            'two Version fields' => [
                $version + ['dx_version_2' => self::field('@SCT-VERSION-OF="dx"')],
                ['dx' => ['Problem: dx has more than one Version field: dx_version, dx_version_2. Keep only one.']],
            ],
            'field tagged as its own source' => [
                $version + ['dx' => self::field('@SCT-TERM-OF="dx"')],
                ['dx' => ['Problem: dx is tagged as its own Source field.']],
            ],
            'Source field that is also filled' => [
                $version + [
                    'dx_term' => self::field('@SCT-TERM-OF="dx"'),
                    'dx' => self::field('@SCT-TERM-OF="op"'),
                ],
                ['dx' => ['Problem: dx is a filled field of op, so it can\'t be a Source field.']],
            ],
            'unknown term type' => [
                $version + ['dx_term' => self::field('@SCT-TERM-OF="dx" @SCT-TERM-TYPE="Synonym"')],
                ['dx' => ['Problem: dx_term: unknown term type "Synonym". @SCT-TERM-TYPE must be "FSN" or "PT".']],
            ],
            'conflicting tags for one Source field' => [
                ['dx_version' => self::field('@SCT-VERSION-OF="dx" @SCT-TERM-OF="dx"')],
                ['dx' => ['Problem: dx_version has conflicting tags: @SCT-TERM-OF, @SCT-VERSION-OF.']],
            ],
            'conflicting tags for two Source fields' => [
                $version + [
                    'dz' => self::SOURCE,
                    'dz_version' => self::field('@SCT-VERSION-OF="dz"'),
                    'term' => self::field('@SCT-TERM-OF="dx" @SCT-SEMTAG-OF="dz"'),
                ],
                [
                    'dx' => ['Problem: term has conflicting tags: @SCT-TERM-OF, @SCT-SEMTAG-OF.'],
                    'dz' => ['Problem: term has conflicting tags: @SCT-TERM-OF, @SCT-SEMTAG-OF.'],
                ],
            ],
            'one tag naming two Source fields' => [
                $version + [
                    'dz' => self::SOURCE,
                    'dz_version' => self::field('@SCT-VERSION-OF="dz"'),
                    'term' => self::field('@SCT-TERM-OF="dx" @SCT-TERM-OF="dz"'),
                ],
                [
                    'dx' => ['Problem: term has conflicting tags: @SCT-TERM-OF, @SCT-TERM-OF.'],
                    'dz' => ['Problem: term has conflicting tags: @SCT-TERM-OF, @SCT-TERM-OF.'],
                ],
            ],
            'two term types' => [
                $version + ['t' => self::field('@SCT-TERM-OF="dx" @SCT-TERM-TYPE="FSN" @SCT-TERM-TYPE="PT"')],
                ['dx' => ['Problem: t has conflicting tags: @SCT-TERM-OF, @SCT-TERM-TYPE, @SCT-TERM-TYPE.']],
            ],
            'term type on another kind of field' => [
                $version + ['dx_tag' => self::field('@SCT-SEMTAG-OF="dx" @SCT-TERM-TYPE="FSN"')],
                ['dx' => ['Problem: dx_tag has conflicting tags: @SCT-SEMTAG-OF, @SCT-TERM-TYPE.']],
            ],
            'several mistakes at once' => [
                ['dx_term' => self::field('@SCT-TERM-OF="dx" @SCT-TERM-TYPE="x"', 'summary')],
                ['dx' => [
                    'Problem: dx_term: unknown term type "x". @SCT-TERM-TYPE must be "FSN" or "PT".',
                    'Problem: dx_term is on the instrument summary, but dx is on visit. They must be on the same one.',
                    'Problem: dx has no Version field. Add a field with @SCT-VERSION-OF="dx".',
                ]],
            ],
        ];
    }

    public function testWarnsAboutFieldsThatMayNotWorkButKeepsUsingThem(): void
    {
        $rows = $this->rows([
            'dx' => ['choices' => 'BIOPORTAL:ICD10'] + self::SOURCE,
            'dx_term' => self::field('@SCT-TERM-OF="dx"') + ['validation' => 'alpha_only'],
            'dx_version' => self::field('@SCT-VERSION-OF="dx"'),
            'op' => self::SOURCE,
            'op_version' => self::field('@SCT-VERSION-OF="op"'),
        ]);

        self::assertSame(
            [
                "Warning: dx isn't set to search the FHIR Ontology Provider. Check that it is the right field.",
                'Warning: dx_term has validation (alpha_only), so REDCap may refuse the text this module writes. Remove it.',
            ],
            $rows['dx']['warnings']
        );
        self::assertSame([], $rows['op']['warnings']);
        self::assertSame(['OK', 'OK'], array_column($rows, 'status'));
        self::assertSame([[], []], array_column($rows, 'problems'));
    }

    public function testSaysSoWhenNoFieldIsTagged(): void
    {
        $redcap = new FakeRedcap();
        $redcap->createProject(7, ['dx' => self::SOURCE]);

        self::assertStringContainsString('No field in this project has one of these tags', $redcap->openProjectPage(7));
    }

    public function testIsOnlyForUsersWithProjectDesignRights(): void
    {
        $redcap = new FakeRedcap();
        $redcap->createProject(7, [
            'dx' => self::SOURCE,
            'dx_version' => self::field('@SCT-VERSION-OF="dx"'),
        ]);

        $html = $redcap->openProjectPage(7, false);

        self::assertStringContainsString('needs Project Design and Setup rights', $html);
        self::assertStringNotContainsString('dx', $html);
        self::assertArrayNotHasKey('no-auth-pages', $redcap->config);
    }

    public function testEscapesTextFromTheProject(): void
    {
        $attack = '<img src=x onerror=alert(1)>';
        $redcap = new FakeRedcap();
        $redcap->createProject(7, [
            'dx' => self::SOURCE,
            'a' => self::field("@SCT-TERM-OF='$attack'"),
            'b' => self::field("@SCT-TERM-OF='dx' @SCT-TERM-TYPE='$attack'", $attack),
            'c' => self::field('@SCT-VERSION-OF="dx"') + ['validation' => $attack],
        ]);

        $html = $redcap->openProjectPage(7);

        self::assertStringNotContainsString('<img', $html);
        self::assertSame(5, substr_count($html, '&lt;img src=x onerror=alert(1)&gt;'));
    }

    public function testListsItsTagsWithTheirSyntaxInREDCapsActionTagList(): void
    {
        $tags = array_column((new FakeRedcap())->config['action-tags'] ?? [], 'description', 'tag');

        self::assertSame(['@SCT-TERM-OF', '@SCT-TERM-TYPE', '@SCT-SEMTAG-OF', '@SCT-VERSION-OF'], array_keys($tags));
        self::assertStringContainsString('@SCT-TERM-OF="source_field"', $tags['@SCT-TERM-OF']);
        self::assertStringContainsString('@SCT-TERM-TYPE="FSN"', $tags['@SCT-TERM-TYPE']);
        self::assertStringContainsString('@SCT-TERM-TYPE="PT"', $tags['@SCT-TERM-TYPE']);
        self::assertStringContainsString('@SCT-SEMTAG-OF="source_field"', $tags['@SCT-SEMTAG-OF']);
        self::assertStringContainsString('@SCT-VERSION-OF="source_field"', $tags['@SCT-VERSION-OF']);
    }

    /** @return array{form: string, annotation: string} */
    private static function field(string $annotation, string $form = 'visit'): array
    {
        return ['form' => $form, 'annotation' => $annotation];
    }

    /**
     * Opens the project page as a designer and reads its table.
     *
     * @param array<string, array<string, string>> $fields
     * @return array<string, array{status: string, filled: list<string>, problems: list<string>, warnings: list<string>}>
     */
    private function rows(array $fields): array
    {
        $redcap = new FakeRedcap();
        $redcap->createProject(7, $fields);
        $document = new DOMDocument();
        self::assertTrue($document->loadHTML('<?xml encoding="UTF-8">' . $redcap->openProjectPage(7)));
        $xpath = new DOMXPath($document);

        $rows = [];
        foreach ($xpath->query('//tbody/tr') as $row) {
            $texts = static function (string $path) use ($xpath, $row): array {
                $texts = [];
                foreach ($xpath->query($path, $row) as $node) {
                    $texts[] = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
                }
                return $texts;
            };
            $rows[$texts('th')[0]] = [
                'status' => $texts('td[1]')[0],
                'filled' => $texts('td[2]//li'),
                'problems' => $texts('td[3]//li[starts-with(., "Problem: ")]'),
                'warnings' => $texts('td[3]//li[starts-with(., "Warning: ")]'),
            ];
        }
        return $rows;
    }
}
