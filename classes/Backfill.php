<?php

namespace DrMayu7\FhirOntologyCompanion;

/** Fills the Filled fields of a project's existing records. */
final class Backfill
{
    private RecordAccess $records;
    private FhirClient $server;

    public function __construct(RecordAccess $records, FhirClient $server)
    {
        $this->records = $records;
        $this->server = $server;
    }

    /**
     * Fills the rows whose Version field doesn't record the code that is in their Source field. Their old values describe
     * another code, so they are blanked if the new one has no answer (ADR-0006).
     *
     * @param list<array{
     *     field: string,
     *     filled: list<array{field: string, tag: string, termType: string|null}>,
     *     problems: list<string>,
     *     ...
     * }> $sources from TagReader
     * @return array{
     *     filled: int,
     *     alreadyFilled: int,
     *     blanked: int,
     *     unknownCodes: array<int|string, int>,
     *     problems: list<string>
     * } counts of rows, also by code for those the server doesn't know, and what else wasn't filled
     */
    public function run(array $sources): array
    {
        $report = ['filled' => 0, 'alreadyFilled' => 0, 'blanked' => 0, 'unknownCodes' => [], 'problems' => []];
        $usable = self::usableSources($sources, $report['problems']);
        $fields = [];
        foreach ($usable as $source) {
            array_push($fields, $source['field'], ...array_column($source['filled'], 'field'));
        }
        if ($fields === []) {
            return $report;
        }

        $skipped = 0;
        foreach ($this->records->rows($fields) as $record => $events) {
            if ($events === null) {
                $skipped++;
                continue;
            }
            foreach ($events as $event => $values) {
                foreach ($usable as $source) {
                    $this->updateRow((string) $record, $event, $source, $values, $report);
                }
            }
        }
        if ($skipped > 0) {
            $report['problems'][] = "Records with repeating forms or events, which this version skips: $skipped.";
        }
        return $report;
    }

    /**
     * Makes the Filled fields of one Source field agree with its code, or blanks them. They have a write of their own,
     * because one field that REDCap refuses makes it reject the whole call.
     *
     * @param array{
     *     field: string,
     *     version: string,
     *     filled: list<array{field: string, tag: string, termType: string|null}>
     * } $source
     * @param array<string, mixed> $row the row's current values by field
     * @param array{
     *     filled: int,
     *     alreadyFilled: int,
     *     blanked: int,
     *     unknownCodes: array<int|string, int>,
     *     problems: list<string>
     * } $report gains the outcome
     */
    private function updateRow(string $record, int $event, array $source, array $row, array &$report): void
    {
        $code = self::code($row[$source['field']] ?? null);
        if ($code !== null && str_starts_with((string) ($row[$source['version']] ?? ''), "$code|")) {
            $report['alreadyFilled']++;
            return;
        }
        $name = "Record $record, {$source['field']}" . ($code === null ? '' : " (code $code)");

        $fields = array_column($source['filled'], 'field');
        $values = array_fill_keys($fields, '');
        $found = false;
        if ($code !== null) {
            $lookup = $this->server->lookup($code);
            if ($lookup->error === null) {
                $found = true;
                $values = self::values($source['filled'], $code, $lookup);
            } elseif ($lookup->notFound) {
                $report['unknownCodes'][$code] = ($report['unknownCodes'][$code] ?? 0) + 1;
            } else {
                $report['problems'][] = "$name: {$lookup->error}.";
            }
        }

        $changed = array_filter(
            $fields,
            static fn (string $field): bool => (string) ($row[$field] ?? '') !== $values[$field]
        );
        if ($changed === []) {
            return;
        }
        $error = $this->records->save($record, [$event => $values]);
        if ($error !== null) {
            $report['problems'][] = $found
                ? "$name: REDCap did not save it: $error"
                : "$name: old values are still in its filled fields, because REDCap did not blank them: $error";
            return;
        }
        $report[$found ? 'filled' : 'blanked']++;
        $blank = array_keys($values, '', true);
        if ($found && $blank !== []) {
            $report['problems'][] = "$name: the terminology server supplied nothing for " . implode(', ', $blank) . '.';
        }
    }

    /**
     * Leaves out Source fields with problems, and Filled fields that are themselves tagged as a Source field, because
     * a Source field is never written.
     *
     * @param list<array{
     *     field: string,
     *     filled: list<array{field: string, tag: string, termType: string|null}>,
     *     problems: list<string>,
     *     ...
     * }> $sources
     * @param list<string> $problems gains the Filled fields left out
     * @return list<array{
     *     field: string,
     *     version: string,
     *     filled: list<array{field: string, tag: string, termType: string|null}>
     * }>
     */
    private static function usableSources(array $sources, array &$problems): array
    {
        $names = array_column($sources, 'field');
        $usable = [];
        foreach ($sources as $source) {
            if ($source['problems'] !== []) {
                continue;
            }
            $filled = [];
            $version = null;
            foreach ($source['filled'] as $field) {
                if (in_array($field['field'], $names, true)) {
                    $problems[] = "{$field['field']} is not filled, because it is also a Source field.";
                    continue;
                }
                $filled[] = $field;
                if ($field['tag'] === TagReader::VERSION_OF) {
                    $version = $field['field'];
                }
            }
            if ($version !== null) {
                $usable[] = ['field' => $source['field'], 'version' => $version, 'filled' => $filled];
            }
        }
        return $usable;
    }

    /**
     * @param mixed $codedValue
     * @return string|null the SNOMED CT code in it
     */
    private static function code($codedValue): ?string
    {
        $pattern = '~^([0-9]{6,18})\|' . preg_quote(FhirClient::SYSTEM, '~') . '$~D';
        return is_string($codedValue) && preg_match($pattern, $codedValue, $match) === 1 ? $match[1] : null;
    }

    /**
     * @param list<array{field: string, tag: string, termType: string|null}> $filled
     * @return array<string, string> a value for every Filled field, blank where the server didn't supply one
     */
    private static function values(array $filled, string $code, Lookup $lookup): array
    {
        $values = [];
        foreach ($filled as ['field' => $field, 'tag' => $tag, 'termType' => $termType]) {
            $values[$field] = (string) match ($tag) {
                TagReader::TERM_OF => $termType === 'FSN' ? $lookup->fsn : $lookup->pt,
                TagReader::SEMTAG_OF => $lookup->semanticTag(),
                TagReader::VERSION_OF => "$code|{$lookup->editionVersion}",
            };
        }
        return $values;
    }
}
