<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;
use DrMayu7\FhirOntologyCompanion\Tests\support\FakeTerminologyServer;
use DrMayu7\FhirOntologyCompanion\Tests\support\LookupReply;
use PHPUnit\Framework\TestCase;

/** Clicks "Fill missing" on the project page. The codes and terms are invented (ADR-0008). */
final class FillMissingTest extends TestCase
{
    private const SETTINGS = [
        'server-address' => 'https://terminology.example.org/fhir',
        'timeout' => '7',
        'edition' => '900000000000207008',
        'release' => '20251101',
        'dialect' => 'en-GB',
    ];
    private const VERSION = 'http://snomed.info/sct/900000000000207008/version/20251101';
    private const FIELDS = [
        'dx' => ['form' => 'visit', 'annotation' => '', 'choices' => 'FHIR:http://example.org/vs'],
        'dx_fsn' => ['form' => 'visit', 'annotation' => '@SCT-TERM-OF="dx" @SCT-TERM-TYPE="FSN"'],
        'dx_pt' => ['form' => 'visit', 'annotation' => '@SCT-TERM-OF="dx"'],
        'dx_tag' => ['form' => 'visit', 'annotation' => '@SCT-SEMTAG-OF="dx"'],
        'dx_version' => ['form' => 'visit', 'annotation' => '@SCT-VERSION-OF="dx"'],
    ];
    private const CODE = '19999999103|http://snomed.info/sct';
    private const FILLED = [
        'dx_fsn' => 'Purple elbow (disorder)',
        'dx_pt' => 'Purple elbow',
        'dx_tag' => 'disorder',
        'dx_version' => '19999999103|' . self::VERSION,
    ];

    private const SECOND_SOURCE = [
        'op' => ['form' => 'visit', 'annotation' => ''],
        'op_term' => ['form' => 'visit', 'annotation' => '@SCT-TERM-OF="op"'],
        'op_version' => ['form' => 'visit', 'annotation' => '@SCT-VERSION-OF="op"'],
    ];

    private FakeRedcap $redcap;
    private FakeTerminologyServer $server;

    protected function setUp(): void
    {
        $this->redcap = new FakeRedcap();
        $this->server = new FakeTerminologyServer();
        $this->useSettings([]);
        $this->redcap->createProject(7, self::FIELDS);
    }

    public function testFillsAllFieldsOfARowTogetherFromOneReply(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, self::purpleElbow());

        $html = $this->clickFillMissing();

        self::assertSame(['dx' => self::CODE] + self::FILLED, $this->redcap->record(7, '1'));
        self::assertCount(1, $this->server->requests());
        self::assertCount(1, $this->redcap->saves());
        self::assertStringContainsString('Rows filled: 1', $html);
    }

    public function testRunningItAgainMakesNoRequestsAndNoWrites(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, self::purpleElbow());
        $this->clickFillMissing();

        $text = $this->clickFillMissing();

        self::assertCount(1, $this->server->requests());
        self::assertCount(1, $this->redcap->saves());
        self::assertStringContainsString('Rows filled: 0. Already filled: 1.', $text);
    }

    /** @dataProvider otherCodes */
    public function testReplacesEveryFieldOfARowWhoseCodeChanged(string $recorded): void
    {
        $this->redcap->importRecord(7, '1', [
            'dx' => self::CODE,
            'dx_fsn' => 'Square knee (finding)',
            'dx_pt' => 'Square knee',
            'dx_tag' => 'finding',
            'dx_version' => "$recorded|" . self::VERSION,
        ]);
        $this->server->willReply(200, LookupReply::snowstorm('Purple elbow', [], self::VERSION));

        $this->clickFillMissing();

        self::assertSame(
            ['dx' => self::CODE, 'dx_fsn' => '', 'dx_pt' => 'Purple elbow', 'dx_tag' => '', 'dx_version' => self::FILLED['dx_version']],
            $this->redcap->record(7, '1')
        );
    }

    /** @return array<string, array{string}> */
    public function otherCodes(): array
    {
        return ['another code' => ['29999999105'], 'a longer code that starts the same' => ['1999999910399']];
    }

    public function testLeavesRowsWithoutASnomedCodeAlone(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => '']);
        $this->redcap->importRecord(7, '2', ['dx' => '1234-5|http://loinc.org']);
        $this->redcap->importRecord(7, '3', ['dx' => self::CODE . '/other']);

        $this->clickFillMissing();

        self::assertSame([], $this->server->requests());
        self::assertSame([], $this->redcap->saves());
    }

    /** @dataProvider serverFormats */
    public function testUnderstandsEachServersReplyAndFillsInactiveConcepts(string $reply): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, $reply);

        $this->clickFillMissing();

        self::assertSame(['dx' => self::CODE] + self::FILLED, $this->redcap->record(7, '1'));
    }

    /** @return array<string, array{string}> */
    public function serverFormats(): array
    {
        $designations = [
            ['en', LookupReply::SYNONYM, 'Purple elbow'],
            ['en', LookupReply::FSN, 'Purple elbow (disorder)'],
        ];
        $formats = [];
        foreach (['active' => false, 'inactive' => true] as $status => $inactive) {
            $values = ['Purple elbow', $designations, self::VERSION, $inactive];
            $formats += [
                "Snowstorm, $status" => [LookupReply::snowstorm(...$values)],
                "Snowstorm 8 to 10, $status" => [LookupReply::olderSnowstorm(...$values)],
                "Snowstorm Lite, $status" => [LookupReply::snowstormLite(...$values)],
                "Ontoserver, $status" => [LookupReply::ontoserver(...$values)],
            ];
        }
        return $formats;
    }

    /**
     * @dataProvider choicesOfFsn
     * @param list<array{string|null, string, string}> $designations
     */
    public function testChoosesTheFsnByTypeAndLanguage(array $designations, string $fsn, string $tag): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, LookupReply::snowstorm('Purple elbow', $designations, self::VERSION));

        $this->clickFillMissing();

        $record = $this->redcap->record(7, '1');
        self::assertSame([$fsn, 'Purple elbow', $tag], [$record['dx_fsn'], $record['dx_pt'], $record['dx_tag']]);
    }

    /** @return array<string, array{list<array{string|null, string, string}>, string, string}> */
    public function choicesOfFsn(): array
    {
        $fsn = LookupReply::FSN;
        $english = ['en', $fsn, 'Purple elbow (disorder)'];
        $expected = ['Purple elbow (disorder)', 'disorder'];
        return [
            'another language first' => [[['sv', $fsn, 'Lila armbåge (sjukdom)'], $english], ...$expected],
            'another language last' => [[$english, ['sv', $fsn, 'Lila armbåge (sjukdom)']], ...$expected],
            'a synonym that looks like an FSN' => [[['en', LookupReply::SYNONYM, 'Elbow (purple)'], $english], ...$expected],
            'two in English' => [[$english, ['en', $fsn, 'Violet elbow (finding)']], ...$expected],
            'the other dialect first' => [
                [['en-US', $fsn, 'Gray elbow (disorder)'], ['en-GB', $fsn, 'Grey elbow (disorder)']],
                'Grey elbow (disorder)',
                'disorder',
            ],
            'no language given' => [[[null, $fsn, 'Purple elbow (disorder)']], ...$expected],
            'only another language' => [[['sv', $fsn, 'Lila armbåge (sjukdom)']], '', ''],
            'brackets inside the term' => [
                [['en', $fsn, 'Elbow (left) purple (body structure)']],
                'Elbow (left) purple (body structure)',
                'body structure',
            ],
            'no semantic tag' => [[['en', $fsn, 'Elbow (left) purple']], 'Elbow (left) purple', ''],
        ];
    }

    /**
     * @dataProvider editionsAndDialects
     * @param array<string, string> $settings
     */
    public function testNamesTheConfiguredEditionReleaseAndDialect(array $settings, string $version, string $dialect): void
    {
        $this->useSettings($settings);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, self::purpleElbow());

        $this->clickFillMissing();

        [$address, $query] = explode('?', $this->server->requests()[0][CURLOPT_URL]);
        parse_str($query, $parameters);
        self::assertSame('https://terminology.example.org/fhir/CodeSystem/$lookup', $address);
        self::assertSame([
            'system' => 'http://snomed.info/sct',
            'code' => '19999999103',
            'version' => $version,
            'displayLanguage' => $dialect,
        ], $parameters);
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public function editionsAndDialects(): array
    {
        $edition = 'http://snomed.info/sct/900000000000207008';
        return [
            'a release' => [[], "$edition/version/20251101", 'en-GB'],
            'no release' => [['release' => ''], $edition, 'en-GB'],
            'US English' => [['dialect' => 'en-US'], "$edition/version/20251101", 'en-US'],
            'another Edition' => [
                ['edition' => '32506021000036107', 'release' => ''],
                'http://snomed.info/sct/32506021000036107',
                'en-GB',
            ],
            'address ending in a slash' => [
                ['server-address' => 'https://terminology.example.org/fhir/'],
                "$edition/version/20251101",
                'en-GB',
            ],
        ];
    }

    public function testRecordsTheReleaseTheServerReports(): void
    {
        $this->useSettings(['release' => '']);
        $version = 'http://snomed.info/sct/900000000000207008/version/20260101';
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, LookupReply::snowstorm('Purple elbow', [], $version));

        $this->clickFillMissing();

        self::assertSame("19999999103|$version", $this->redcap->record(7, '1')['dx_version']);
    }

    /** curl reads a timeout of 0 as no limit, so a blank setting must not reach it. */
    public function testLimitsTheWholeRequestAndDefaultsToThreeSeconds(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        foreach (['7', '', null] as $timeout) {
            $this->useSettings(['timeout' => $timeout]);
            $this->clickFillMissing();
        }

        self::assertSame([7, 3, 3], array_column($this->server->requests(), CURLOPT_TIMEOUT));
    }

    public function testChecksCertificatesAndRefusesRedirects(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->clickFillMissing();

        $request = $this->server->requests()[0];
        self::assertTrue($request[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(2, $request[CURLOPT_SSL_VERIFYHOST]);
        self::assertFalse($request[CURLOPT_FOLLOWLOCATION]);
    }

    /** @dataProvider failedReplies */
    public function testReportsAFailedLookupAndCarriesOn(?int $status, string $body, string $reason): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->redcap->importRecord(7, '2', ['dx' => self::CODE]);
        $status === null ? $this->server->willTimeOut() : $this->server->willReply($status, $body);
        $this->server->willReply(200, self::purpleElbow());

        $text = $this->clickFillMissing();

        self::assertSame(['dx' => self::CODE], $this->redcap->record(7, '1'));
        self::assertSame(['dx' => self::CODE] + self::FILLED, $this->redcap->record(7, '2'));
        self::assertStringContainsString('Rows filled: 1.', $text);
        self::assertStringContainsString("Record 1, dx (code 19999999103): $reason", $text);
    }

    /** @return array<string, array{int|null, string, string}> */
    public function failedReplies(): array
    {
        $status = static fn (int $code): string => "the terminology server answered with HTTP status $code";
        return [
            'timeout' => [null, '', 'the terminology server could not be reached'],
            'redirect' => [302, '', $status(302)],
            'status 400 with a usable body' => [400, self::purpleElbow(), $status(400)],
            'unknown code' => [404, '{"resourceType":"OperationOutcome"}', $status(404)],
            'server error' => [500, 'oops', $status(500)],
            'not JSON' => [200, '<html></html>', "the terminology server's reply could not be read"],
            'another resource' => [200, '{"resourceType":"OperationOutcome"}', "the terminology server's reply could not be read"],
            'malformed parameters' => [
                200,
                '{"resourceType":"Parameters","parameter":[1,{"name":"designation","part":"x"},{"name":["version"]}]}',
                "the terminology server didn't say which release its answer came from",
            ],
            'no release' => [
                200,
                LookupReply::snowstorm('Purple elbow', [], null),
                "the terminology server didn't say which release its answer came from",
            ],
            'Edition without a release' => [
                200,
                LookupReply::snowstorm('Purple elbow', [], 'http://snomed.info/sct/900000000000207008'),
                "the terminology server didn't say which release its answer came from",
            ],
        ];
    }

    /**
     * @dataProvider refusals
     * @param string|\Throwable $answer
     */
    public function testWritesEachRecordByItselfAndReportsTheOnesRedcapRefuses($answer): void
    {
        foreach (['1', '2', '3'] as $record) {
            $this->redcap->importRecord(7, $record, ['dx' => self::CODE]);
            $this->server->willReply(200, self::purpleElbow());
        }
        $this->redcap->refuseToSave('2', $answer);

        $text = $this->clickFillMissing();

        self::assertSame([[1], [2], [3]], array_map('array_keys', array_column($this->redcap->saves(), 'data')));
        self::assertSame(['dx' => self::CODE], $this->redcap->record(7, '2'));
        self::assertSame(['dx' => self::CODE] + self::FILLED, $this->redcap->record(7, '3'));
        self::assertStringContainsString('Rows filled: 2.', $text);
        self::assertStringContainsString('Record 2, dx (code 19999999103): REDCap did not save it: Invented <b>refusal</b>', $text);
    }

    /** @return array<string, array{string|\Throwable}> */
    public function refusals(): array
    {
        return [
            'returned error' => ['Invented <b>refusal</b>'],
            'exception' => [new \RuntimeException('Invented <b>refusal</b>')],
        ];
    }

    public function testNeverWritesToAFieldThatIsASourceField(): void
    {
        $this->redcap->createProject(7, [
            'op' => ['form' => 'visit', 'annotation' => '@SCT-TERM-OF="dx"'],
            'op_version' => ['form' => 'visit', 'annotation' => '@SCT-VERSION-OF="op"'],
        ] + self::FIELDS);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE, 'op' => self::CODE]);
        $this->server->willReply(200, self::purpleElbow());

        $text = $this->clickFillMissing();

        self::assertSame(['dx' => self::CODE, 'op' => self::CODE] + self::FILLED, $this->redcap->record(7, '1'));
        self::assertStringContainsString('op is not filled, because it is also a Source field.', $text);
    }

    public function testFillsNothingForASourceFieldWhoseVersionFieldIsASourceField(): void
    {
        $this->redcap->createProject(7, [
            'extra' => ['form' => 'visit', 'annotation' => '@SCT-TERM-OF="dx_version"'],
        ] + self::FIELDS);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);

        $text = $this->clickFillMissing();

        self::assertSame([], $this->server->requests());
        self::assertSame([], $this->redcap->saves());
        self::assertStringContainsString('dx_version is not filled, because it is also a Source field.', $text);
    }

    public function testFillsOnlySourceFieldsWithoutProblems(): void
    {
        $this->redcap->createProject(7, self::FIELDS + [
            'op' => ['form' => 'visit', 'annotation' => ''],
            'op_term' => ['form' => 'visit', 'annotation' => '@SCT-TERM-OF="op"'],
        ]);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE, 'op' => self::CODE]);
        $this->server->willReply(200, self::purpleElbow());

        $this->clickFillMissing();

        self::assertSame(['dx' => self::CODE, 'op' => self::CODE] + self::FILLED, $this->redcap->record(7, '1'));
        self::assertCount(1, $this->server->requests());
    }

    public function testFillsEverySourceFieldOfARecord(): void
    {
        $this->redcap->createProject(7, self::FIELDS + self::SECOND_SOURCE);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE, 'op' => '29999999105|http://snomed.info/sct']);
        $this->server->willReply(200, self::purpleElbow());
        $this->server->willReply(200, LookupReply::snowstorm('Square knee', [], self::VERSION));

        $text = $this->clickFillMissing();

        self::assertSame(
            ['dx' => self::CODE, 'op' => '29999999105|http://snomed.info/sct'] + self::FILLED
                + ['op_term' => 'Square knee', 'op_version' => '29999999105|' . self::VERSION],
            $this->redcap->record(7, '1')
        );
        self::assertStringContainsString('Rows filled: 2.', $text);
    }

    public function testAFieldRedcapRefusesAffectsOnlyItsOwnSourceField(): void
    {
        $this->redcap->createProject(7, self::SECOND_SOURCE + self::FIELDS);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE, 'op' => self::CODE]);
        $this->redcap->refuseField('op_term', 'Invented refusal');
        $this->server->willReply(200, self::purpleElbow());
        $this->server->willReply(200, self::purpleElbow());

        $text = $this->clickFillMissing();

        self::assertSame(['dx' => self::CODE, 'op' => self::CODE] + self::FILLED, $this->redcap->record(7, '1'));
        self::assertStringContainsString('Rows filled: 1.', $text);
        self::assertStringContainsString(
            'Record 1, op (code 19999999103): REDCap did not save it: Invented refusal',
            $text
        );
    }

    public function testSaysWhichFieldsTheServerSuppliedNothingFor(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, LookupReply::snowstorm(
            null,
            [['en', LookupReply::FSN, 'Purple elbow']],
            self::VERSION
        ));

        $text = $this->clickFillMissing();

        self::assertStringContainsString(
            'Record 1, dx (code 19999999103): the terminology server supplied nothing for dx_pt, dx_tag.',
            $text
        );
    }

    public function testNeverCutsALongTermShort(): void
    {
        $term = str_repeat('é', 4084);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->server->willReply(200, LookupReply::snowstorm(
            $term,
            [['en', LookupReply::FSN, "$term (disorder)"]],
            self::VERSION
        ));

        $this->clickFillMissing();

        $record = $this->redcap->record(7, '1');
        self::assertSame([$term, "$term (disorder)"], [$record['dx_pt'], $record['dx_fsn']]);
    }

    public function testSkipsRecordsWithRepeatsAndSaysSo(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);
        $this->redcap->importRepeat(7, '1', 'visit', 2, ['dx' => self::CODE]);

        $text = $this->clickFillMissing();

        self::assertSame([], $this->server->requests());
        self::assertSame([], $this->redcap->saves());
        self::assertStringContainsString('Records with repeating forms or events, which this version skips: 1.', $text);
    }

    public function testAsksForTheSiteSettingsInsteadOfSendingAnIncompleteRequest(): void
    {
        $this->redcap = new FakeRedcap();
        $this->redcap->createProject(7, self::FIELDS);
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);

        $text = $this->clickFillMissing();

        self::assertSame([], $this->server->requests());
        self::assertStringContainsString("The module's site settings are incomplete or wrong.", $text);
    }

    public function testNeedsProjectDesignRights(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);

        $this->redcap->openProjectPage(7, false, ['action' => 'fill-missing']);

        self::assertSame([], $this->server->requests());
        self::assertSame([], $this->redcap->saves());
    }

    public function testOpeningThePageFillsNothing(): void
    {
        $this->redcap->importRecord(7, '1', ['dx' => self::CODE]);

        $this->redcap->openProjectPage(7);

        self::assertSame([], $this->server->requests());
        self::assertSame([], $this->redcap->saves());
    }

    private static function purpleElbow(): string
    {
        return LookupReply::snowstorm('Purple elbow', [
            ['en', LookupReply::SYNONYM, 'Violet elbow'],
            ['en', LookupReply::FSN, 'Purple elbow (disorder)'],
            ['en', LookupReply::SYNONYM, 'Purple elbow'],
        ], self::VERSION);
    }

    /** @param array<string, string|null> $changes */
    private function useSettings(array $changes): void
    {
        self::assertNull($this->redcap->saveSystemSettings(array_merge(self::SETTINGS, $changes)));
    }

    /** @return string the text of the page that follows */
    private function clickFillMissing(): string
    {
        $html = $this->redcap->clickOnProjectPage(7, 'Fill missing');
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES)));
    }
}
