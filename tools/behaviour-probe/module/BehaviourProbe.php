<?php

namespace DrMayu7\BehaviourProbe;

use ExternalModules\AbstractExternalModule;
use Throwable;

/**
 * Throwaway module that records how REDCap behaves. UNSAFE: it overwrites data on purpose.
 * Never enable it on a production REDCap. See README.md.
 */
class BehaviourProbe extends AbstractExternalModule
{
    private const HOOK_ARGUMENTS = [
        'project_id', 'record', 'instrument', 'event_id', 'group_id', 'survey_hash', 'response_id', 'repeat_instance',
    ];

    private static bool $writing = false;

    /** Takes whatever REDCap passes, so that missing or extra arguments show up in the log. */
    public function redcap_save_record(...$arguments)
    {
        $described = [];
        for ($i = 0; $i < max(count($arguments), count(self::HOOK_ARGUMENTS)); $i++) {
            $name = ($i + 1) . ' ' . (self::HOOK_ARGUMENTS[$i] ?? 'unknown');
            $described[$name] = array_key_exists($i, $arguments) ? self::describe($arguments[$i]) : 'not passed';
        }
        $projectId = (int) ($arguments[0] ?? 0);
        $record = (string) ($arguments[1] ?? '');
        $form = (string) ($arguments[2] ?? '');
        $eventId = (int) ($arguments[3] ?? 0);

        $this->addToLog('Save hook called', [
            'arguments' => $described,
            "during this module's own write" => self::$writing,
            'on a survey page' => $this->isSurveyPage(),
            'getRepeatingForms for this event' => self::attempt(
                fn () => self::describe($this->getRepeatingForms($eventId, $projectId))
            ),
            'locks' => $this->locks($projectId, $record),
        ]);

        // Without this check the module would loop if its own write runs the hook again.
        if (self::$writing || $form === '') {
            return;
        }
        $chosen = array_filter((array) $this->getProjectSetting('hook-fields', $projectId));
        if ($chosen === []) {
            return;
        }
        foreach (array_intersect($chosen, $this->getFieldNames($form, $projectId)) as $field) {
            $this->write('save hook', [
                'project' => $projectId,
                'record' => $record,
                'event' => $eventId,
                'form' => $form,
                'instance' => (int) ($arguments[7] ?? 1),
                'field' => $field,
            ], 'overwrite', self::uniqueText());
        }
    }

    /**
     * Carries out a form sent from the project page.
     *
     * @param array<mixed> $post
     * @return string|null what to tell the tester
     */
    public function handlePagePost(array $post): ?string
    {
        $value = static fn (string $key): string => trim((string) ($post[$key] ?? ''));
        if ($value('action') === 'clear') {
            $this->removeLogs('log_id > ?', [0]);
            return 'The log is empty.';
        }
        if ($value('action') === 'setting') {
            $text = self::uniqueText();
            $this->addToLog('System setting written', ['stored' => self::attempt(function () use ($text) {
                $this->setSystemSetting('probe-setting', $text);
                return $this->getSystemSetting('probe-setting') === $text;
            })]);
            return 'Done. The answer is the first entry in the log.';
        }
        if ($value('action') !== 'write') {
            return null;
        }

        $projectId = (int) $this->getProjectId();
        try {
            $form = (string) $this->getProject($projectId)->getFormForField($value('field'));
        } catch (Throwable $error) {
            $form = '';
        }
        if ($form === '') {
            return 'This project has no field with that name.';
        }
        if ($value('what') === 'dictionary') {
            $this->addToLog('Data dictionary read', [
                'field' => $value('field'),
                'entry' => self::attempt(
                    fn () => \REDCap::getDataDictionary($projectId, 'array')[$value('field')] ?? 'not listed'
                ),
            ]);
            return 'Done. The answer is the first entry in the log.';
        }
        $target = [
            'project' => $projectId,
            'record' => $value('record'),
            'event' => (int) $value('event'),
            'form' => $form,
            'instance' => max(1, (int) $value('instance')),
            'field' => $value('field'),
        ];
        if (empty($this->recordData($target))) {
            return 'This project has no record with that ID in that event.';
        }

        if ($value('what') === 'read') {
            $this->addToLog('Value read', [
                'field' => $target['field'],
                'value' => self::describe($this->storedValue($target)),
                'locks' => $this->locks($projectId, $target['record']),
            ]);
            return 'Done. The answer is the first entry in the log.';
        }
        if ($value('when') === 'cron') {
            $this->setProjectSetting('queued-write', json_encode([$target, $value('what')]), $projectId);
            return 'The cron will write within a few minutes. Open this page again to see the result.';
        }
        $this->writeInEachMode('project page', $target, $value('what'));
        return 'Done. The answers are the first entries in the log.';
    }

    /**
     * Does the writes that were left for the cron on the project page.
     *
     * @param array<string, mixed> $cron
     */
    public function runQueuedWrites($cron)
    {
        foreach ($this->getProjectsWithModuleEnabled() as $projectId) {
            $this->setProjectId($projectId);
            $queued = $this->getProjectSetting('queued-write', $projectId);
            if ($queued) {
                $this->removeProjectSetting('queued-write', $projectId);
                $this->writeInEachMode('cron', ...json_decode($queued, true));
            }
        }
    }

    /** @return list<array{timestamp: string, message: string, details: string}> newest first */
    public function logEntries(): array
    {
        $result = $this->queryLogs(
            'select log_id, timestamp, message, details where log_id > ? order by log_id desc',
            [0]
        );
        $entries = [];
        while ($entry = $result->fetch_assoc()) {
            $entries[] = $entry;
        }
        return $entries;
    }

    /** @param array{project: int, record: string, event: int, form: string, instance: int, field: string} $target */
    private function writeInEachMode(string $from, array $target, string $kind): void
    {
        foreach (['normal', 'overwrite'] as $mode) {
            // Different text each time, so that the second write can't be mistaken for the first.
            $text = self::uniqueText();
            $value = ['blank' => '', 'long' => str_pad($text . ' ', 4093, 'x') . 'END'][$kind] ?? $text;
            $this->write($from, $target, $mode, $value);
        }
    }

    /**
     * Writes one value and logs what REDCap answered and what is stored afterwards.
     *
     * @param array{project: int, record: string, event: int, form: string, instance: int, field: string} $target
     */
    private function write(string $from, array $target, string $overwriteMode, string $value): void
    {
        if ($this->getProjectStatus($target['project']) !== 'DEV') {
            $this->addToLog('Write refused', [
                'reason' => 'This module writes only in a project in Development status.',
            ]);
            return;
        }

        $details = ['written from' => $from, 'field' => $target['field'], 'overwrite mode' => $overwriteMode];
        self::$writing = true;
        try {
            $details['locks before'] = $this->locks($target['project'], $target['record']);
            [$data, $details['written to']] = $this->row($target, $value);
            $details['value before'] = self::describe($this->storedValue($target));
            $details['value sent'] = self::describe($value);
            $details['saveData returned'] = \REDCap::saveData([
                'project_id' => $target['project'],
                'dataFormat' => 'array',
                'data' => $data,
                'overwriteBehavior' => $overwriteMode,
            ]);
            $after = $this->storedValue($target);
            $details['value after'] = self::describe($after);
            $details['value after is what was sent'] = (string) $after === $value;
            $details['locks after'] = $this->locks($target['project'], $target['record']);
        } catch (Throwable $error) {
            $details['exception'] = get_class($error) . ': ' . $error->getMessage();
        } finally {
            self::$writing = false;
        }
        $this->addToLog('Write finished', $details);
    }

    /**
     * @param array{project: int, record: string, event: int, form: string, instance: int, field: string} $target
     * @return array{array<mixed>, string} the value in REDCap's "array" format, and the row it belongs to in words
     */
    private function row(array $target, string $value): array
    {
        $values = [$target['field'] => $value];
        $key = $this->repeatKey($target);
        if ($key === null) {
            return [[$target['record'] => [$target['event'] => $values]], 'a form that does not repeat'];
        }
        $rows = [$target['event'] => [$key => [$target['instance'] => $values]]];
        return [
            [$target['record'] => ['repeat_instances' => $rows]],
            "row {$target['instance']} of a repeating " . ($key === '' ? 'event' : 'form'),
        ];
    }

    /**
     * @param array{project: int, record: string, event: int, form: string, instance: int, field: string} $target
     * @return mixed null when nothing is stored
     */
    private function storedValue(array $target)
    {
        $record = $this->recordData($target);
        $key = $this->repeatKey($target);
        $row = $key === null
            ? $record[$target['event']] ?? []
            : $record['repeat_instances'][$target['event']][$key][$target['instance']] ?? [];
        return $row[$target['field']] ?? null;
    }

    /**
     * @param array{project: int, record: string, event: int, form: string, instance: int, field: string} $target
     * @return array<mixed> in REDCap's "array" format, or empty if there is no such record
     */
    private function recordData(array $target): array
    {
        $data = \REDCap::getData(
            $target['project'],
            'array',
            [$target['record']],
            [$this->getRecordIdField($target['project']), $target['field']],
            [$target['event']]
        );
        return $data[$target['record']] ?? [];
    }

    /**
     * @param array{project: int, record: string, event: int, form: string, instance: int, field: string} $target
     * @return string|null the form's name if it repeats, '' if the whole event repeats, null if neither does
     */
    private function repeatKey(array $target): ?string
    {
        $repeating = $this->getRepeatingForms($target['event'], $target['project']);
        if (in_array($target['form'], $repeating, true)) {
            return $target['form'];
        }
        // The docs don't say how a repeating event is reported. The hook logs the real answer.
        return in_array(null, $repeating, true) || in_array('', $repeating, true) ? '' : null;
    }

    private static function uniqueText(): string
    {
        return 'probe ' . bin2hex(random_bytes(4));
    }

    /**
     * Every lock on the record, as the core tables have it.
     *
     * @return array<string, mixed>
     */
    private function locks(int $projectId, string $record): array
    {
        return [
            'forms' => $this->rows(
                'select event_id, form_name, instance from redcap_locking_data where project_id = ? and record = ?',
                [$projectId, $record]
            ),
            'whole record' => $this->rows(
                'select arm_id from redcap_locking_records where project_id = ? and record = ?',
                [$projectId, $record]
            ),
        ];
    }

    /**
     * @param list<int|string> $parameters
     * @return list<array<string, mixed>>|string the rows, or why they can't be read
     */
    private function rows(string $sql, array $parameters)
    {
        return self::attempt(function () use ($sql, $parameters) {
            $result = $this->query($sql, $parameters);
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        });
    }

    /**
     * Keeps one failed question from losing the rest of a log entry.
     *
     * @return mixed
     */
    private static function attempt(callable $read)
    {
        try {
            return $read();
        } catch (Throwable $error) {
            return 'Failed: ' . $error->getMessage();
        }
    }

    /** @param array<string, mixed> $details */
    private function addToLog(string $message, array $details): void
    {
        $this->log($message, ['details' => json_encode(
            $details,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        )]);
    }

    /** @param mixed $value */
    private static function describe($value): string
    {
        if ($value === null) {
            return 'null';
        }
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (is_string($value) && mb_strlen($value) > 100) {
            return 'string of ' . mb_strlen($value) . ' characters starting "' . mb_substr($value, 0, 20) . '"';
        }
        return gettype($value) . ' ' . $json;
    }
}
