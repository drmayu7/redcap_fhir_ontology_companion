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
     * Fills the rows whose Version field doesn't record the code that is in their Source field.
     *
     * @param list<array{
     *     field: string,
     *     filled: list<array{field: string, tag: string, termType: string|null}>,
     *     problems: list<string>,
     *     ...
     * }> $sources from TagReader
     * @return array{filled: int, alreadyFilled: int, problems: list<string>} counts of rows, and what wasn't filled
     */
    public function run(array $sources): array
    {
        $report = ['filled' => 0, 'alreadyFilled' => 0, 'problems' => []];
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
            $writes = [];
            $rows = 0;
            foreach ($events as $event => $values) {
                foreach ($usable as $source) {
                    $code = self::code($values[$source['field']] ?? null);
                    if ($code === null) {
                        continue;
                    }
                    if (str_starts_with((string) ($values[$source['version']] ?? ''), "$code|")) {
                        $report['alreadyFilled']++;
                        continue;
                    }
                    $lookup = $this->server->lookup($code);
                    if ($lookup->error !== null) {
                        $report['problems'][] = "Record $record, {$source['field']} (code $code): {$lookup->error}.";
                        continue;
                    }
                    $writes[$event] = self::values($source['filled'], $code, $lookup) + ($writes[$event] ?? []);
                    $rows++;
                }
            }
            if ($writes === []) {
                continue;
            }
            $error = $this->records->save((string) $record, $writes);
            if ($error === null) {
                $report['filled'] += $rows;
            } else {
                $report['problems'][] = "Record $record: REDCap did not save it: $error";
            }
        }
        if ($skipped > 0) {
            $report['problems'][] = "Records with repeating forms or events, which this version skips: $skipped.";
        }
        return $report;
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
        return is_string($codedValue)
            && preg_match('~^([0-9]{6,18})\|http://snomed\.info/sct$~D', $codedValue, $match) === 1 ? $match[1] : null;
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
