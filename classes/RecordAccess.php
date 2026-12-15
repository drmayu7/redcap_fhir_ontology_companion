<?php

namespace DrMayu7\FhirOntologyCompanion;

use Throwable;

/** Reads and writes the rows of one project that have no repeats. */
final class RecordAccess
{
    private int $projectId;

    public function __construct(int $projectId)
    {
        $this->projectId = $projectId;
    }

    /**
     * @param list<string> $fields
     * @return array<int|string, array<int, array<string, mixed>>|null> values by record, event and field; null for a
     *     record with repeating forms or events. PHP turns a record ID such as "12" into an integer key
     */
    public function rows(array $fields): array
    {
        return array_map(
            static fn (array $events): ?array => isset($events['repeat_instances']) ? null : $events,
            (array) \REDCap::getData($this->projectId, 'array', null, $fields)
        );
    }

    /**
     * Saves one record in its own call, because one bad value makes REDCap reject the whole call.
     *
     * @param array<int, array<string, string>> $events values by event and field; a blank clears the field
     * @return string|null why REDCap didn't save it
     */
    public function save(string $record, array $events): ?string
    {
        try {
            $result = \REDCap::saveData([
                'project_id' => $this->projectId,
                'dataFormat' => 'array',
                'data' => [$record => $events],
                'overwriteBehavior' => 'overwrite',
            ]);
        } catch (Throwable $error) {
            return $error->getMessage();
        }
        $errors = (array) ($result['errors'] ?? []);
        return $errors === [] ? null : implode(' ', array_map(
            static fn ($error): string => is_string($error) ? $error : (string) json_encode($error),
            $errors
        ));
    }
}
