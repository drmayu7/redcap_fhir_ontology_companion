<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BehaviourProbeTest extends TestCase
{
    private FakeSite $redcap;

    protected function setUp(): void
    {
        $this->redcap = new FakeSite();
    }

    public function testLogsEveryHookArgumentWithItsTypeIncludingNulls(): void
    {
        $this->redcap->callSaveHook(FakeSite::PROJECT, '7', 'plain', FakeSite::EVENT, null, '', null, 1);

        self::assertSame([
            '1 project_id' => 'integer 16',
            '2 record' => 'string "7"',
            '3 instrument' => 'string "plain"',
            '4 event_id' => 'integer 41',
            '5 group_id' => 'null',
            '6 survey_hash' => 'string ""',
            '7 response_id' => 'null',
            '8 repeat_instance' => 'integer 1',
        ], $this->redcap->logged('Save hook called')[0]['arguments']);
    }

    public function testShowsArgumentsThatWereLeftOutOrAreNew(): void
    {
        $this->redcap->callSaveHook('16', '7');
        $this->redcap->callSaveHook(16, '7', null, 41, null, null, null, 1, ['a' => true]);

        [$short, $long] = $this->redcap->logged('Save hook called');
        self::assertSame('string "16"', $short['arguments']['1 project_id']);
        self::assertSame('not passed', $short['arguments']['3 instrument']);
        self::assertSame('not passed', $short['arguments']['8 repeat_instance']);
        self::assertSame('array {"a":true}', $long['arguments']['9 unknown']);
    }

    public function testLogsSurveySavesWhereNobodyIsSignedIn(): void
    {
        $this->redcap->signedIn = false;

        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, 'abc', 5, 1);

        self::assertTrue($this->redcap->logged('Save hook called')[0]['on a survey page']);
    }

    public function testLogsTheLocksAndRepeatingFormsTheHookSees(): void
    {
        $this->redcap->lockedForms = [['event_id' => 41, 'form_name' => 'plain', 'instance' => 1]];
        $this->redcap->recordLocks = [['arm_id' => 3]];

        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, null, null, 1);

        $call = $this->redcap->logged('Save hook called')[0];
        self::assertSame([['event_id' => 41, 'form_name' => 'plain', 'instance' => 1]], $call['locks']['forms']);
        self::assertSame([['arm_id' => 3]], $call['locks']['whole record']);
        self::assertSame('array ["repeating"]', $call['getRepeatingForms for this event']);
    }

    public function testWritesToTheChosenFieldOnTheSavedFormFromInsideTheHook(): void
    {
        $this->redcap->settings['hook-fields'] = ['plain_written', 'rep_written', null];
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];

        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, null, null, 1);

        $write = $this->redcap->logged('Write finished')[0];
        self::assertCount(1, $this->redcap->saves);
        self::assertSame('save hook', $write['written from']);
        self::assertSame('string "old"', $write['value before']);
        self::assertSame('string "' . $this->redcap->data['7'][41]['plain_written'] . '"', $write['value after']);
        self::assertNotSame('string "old"', $write['value after']);
        self::assertTrue($write['value after is what was sent']);
    }

    public function testShowsThatTheHookRanAgainWithoutLooping(): void
    {
        $this->redcap->settings['hook-fields'] = ['plain_written'];
        $this->redcap->savingDataRunsTheHook = true;

        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, null, null, 1);
        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, null, null, 1);

        self::assertSame(
            [false, true, false, true],
            array_column($this->redcap->logged('Save hook called'), "during this module's own write")
        );
        self::assertCount(2, $this->redcap->saves);
    }

    public function testWritesToTheSavedRowOfARepeatingForm(): void
    {
        $this->redcap->settings['hook-fields'] = ['rep_written'];

        $this->redcap->callSaveHook(16, '7', 'repeating', 41, null, null, null, 2);

        self::assertNotEmpty($this->redcap->data['7']['repeat_instances'][41]['repeating'][2]['rep_written']);
        self::assertSame('row 2 of a repeating form', $this->redcap->logged('Write finished')[0]['written to']);
    }

    public function testWritesToTheSavedRowOfARepeatingEvent(): void
    {
        $this->redcap->settings['hook-fields'] = ['visit_written'];

        $this->redcap->callSaveHook(16, '7', 'visit', FakeSite::REPEATING_EVENT, null, null, null, 3);

        self::assertNotEmpty($this->redcap->data['7']['repeat_instances'][42][''][3]['visit_written']);
        self::assertSame('row 3 of a repeating event', $this->redcap->logged('Write finished')[0]['written to']);
    }

    public function testWritesNothingFromTheHookUntilAFieldIsChosen(): void
    {
        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, null, null, 1);

        self::assertSame([], $this->redcap->saves);
    }

    public function testRefusesToWriteInAProjectThatIsNotInDevelopment(): void
    {
        $this->redcap->settings['hook-fields'] = ['plain_written'];
        $this->redcap->projectStatus = 'PROD';

        $this->redcap->callSaveHook(16, '7', 'plain', 41, null, null, null, 1);

        self::assertSame([], $this->redcap->saves);
        self::assertStringContainsString('Development', $this->redcap->logged('Write refused')[0]['reason']);
    }

    private const WRITE = [
        'action' => 'write', 'record' => '7', 'event' => '41', 'instance' => '1',
        'field' => 'plain_written', 'what' => 'text', 'when' => 'now',
    ];

    /**
     * @dataProvider lockedDataBehaviours
     * @param array<mixed> $errors
     */
    public function testTriesBothOverwriteModesOnALockedFormAndShowsWhatHappened(
        string $behaviour,
        array $errors,
        bool $stored
    ): void {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];
        $this->redcap->lockedForms = [['event_id' => 41, 'form_name' => 'plain', 'instance' => 1]];
        $this->redcap->lockedData = $behaviour;

        $html = $this->redcap->openPage(self::WRITE);

        $writes = $this->redcap->logged('Write finished');
        self::assertSame(['normal', 'overwrite'], array_column($writes, 'overwrite mode'));
        foreach ($writes as $write) {
            self::assertSame('plain', $write['locks before']['forms'][0]['form_name']);
            self::assertSame('plain', $write['locks after']['forms'][0]['form_name']);
            self::assertSame($errors, $write['saveData returned']['errors']);
            self::assertSame($stored, $write['value after is what was sent']);
        }
        self::assertStringContainsString('value after is what was sent', $html);
    }

    /** @return array<string, array{string, array<mixed>, bool}> */
    public function lockedDataBehaviours(): array
    {
        return [
            'REDCap refuses' => ['refused', ['The form is locked.'], false],
            'REDCap skips it silently' => ['skipped', [], false],
            'REDCap overwrites it' => ['applied', [], true],
        ];
    }

    public function testShowsWhichOverwriteModeClearsAValue(): void
    {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];

        $this->redcap->openPage(['what' => 'blank'] + self::WRITE);

        self::assertSame(
            ['string "old"', 'string ""'],
            array_column($this->redcap->logged('Write finished'), 'value after')
        );
    }

    public function testWritesATermOf4096Characters(): void
    {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];

        $this->redcap->openPage(['what' => 'long'] + self::WRITE);

        self::assertSame(4096, mb_strlen($this->redcap->data['7'][41]['plain_written']));
        self::assertStringStartsWith(
            'string of 4096 characters',
            $this->redcap->logged('Write finished')[1]['value after']
        );
    }

    public function testReadsAValueAndItsLocksWithoutWriting(): void
    {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];
        $this->redcap->recordLocks = [['arm_id' => 3]];

        $this->redcap->openPage(['what' => 'read'] + self::WRITE);

        $read = $this->redcap->logged('Value read')[0];
        self::assertSame('string "old"', $read['value']);
        self::assertSame([['arm_id' => 3]], $read['locks']['whole record']);
        self::assertSame([], $this->redcap->saves);
    }

    public function testShowsHowTheDataDictionaryListsAFieldWithoutNeedingARecord(): void
    {
        $entry = ['form_name' => 'plain', 'select_choices_or_calculations' => 'FHIR:http://example.org/vs'];
        $this->redcap->dataDictionary = ['plain_written' => $entry, 'plain_typed' => ['form_name' => 'plain']];

        $this->redcap->openPage(['what' => 'dictionary', 'record' => '', 'event' => ''] + self::WRITE);

        self::assertSame(
            ['field' => 'plain_written', 'entry' => $entry],
            $this->redcap->logged('Data dictionary read')[0]
        );
        self::assertSame([], $this->redcap->saves);
    }

    public function testShowsWhetherASystemSettingWasStored(): void
    {
        $this->redcap->openPage(['action' => 'setting']);
        $this->redcap->systemSettingRefusal = 'Invented refusal';
        $this->redcap->openPage(['action' => 'setting']);

        $answers = array_column($this->redcap->logged('System setting written'), 'stored');
        self::assertEqualsCanonicalizing([true, 'Failed: Invented refusal'], $answers);
        self::assertSame([], $this->redcap->saves);
    }

    public function testWritesOnceFromTheCronWhenAsked(): void
    {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];

        $this->redcap->openPage(['when' => 'cron'] + self::WRITE);
        self::assertSame([], $this->redcap->saves);

        $this->redcap->signedIn = false;
        $this->redcap->runCrons();
        $this->redcap->runCrons();

        self::assertSame(['cron', 'cron'], array_column($this->redcap->logged('Write finished'), 'written from'));
        self::assertCount(2, $this->redcap->saves);
    }

    /**
     * @dataProvider mistakes
     * @param array<string, string> $changes
     */
    public function testExplainsAMistakeInsteadOfCreatingARecord(array $changes, string $explanation): void
    {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];

        self::assertStringContainsString($explanation, $this->redcap->openPage($changes + self::WRITE));
        self::assertSame([], $this->redcap->saves);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public function mistakes(): array
    {
        return [
            'unknown record' => [['record' => '8'], 'no record'],
            'unknown field' => [['field' => 'nope'], 'no field'],
        ];
    }

    public function testPageIsOnlyForPeopleWithProjectDesignRights(): void
    {
        $this->redcap->data['7'][41] = ['plain_written' => 'old'];
        $this->redcap->designRights = false;

        self::assertStringContainsString('Project Design', $this->redcap->openPage(self::WRITE));
        self::assertSame([], $this->redcap->saves);
    }

    public function testPageEscapesWhatItShowsAndCanClearTheLog(): void
    {
        $this->redcap->callSaveHook(16, '<script>x</script>', 'plain', 41, null, null, null, 1);

        self::assertStringNotContainsString('<script>x', $this->redcap->openPage());

        $this->redcap->openPage(['action' => 'clear']);
        self::assertSame([], $this->redcap->log);
    }

    public function testSaysItIsUnsafeWhereverAnAdministratorMeetsIt(): void
    {
        self::assertStringContainsString('UNSAFE', $this->redcap->config['name']);
        self::assertStringContainsString('production', $this->redcap->config['description']);
        self::assertStringContainsString('UNSAFE', $this->redcap->openPage());
    }
}
