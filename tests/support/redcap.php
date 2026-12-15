<?php

declare(strict_types=1);

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;

/** The part of REDCap's own class that the module uses, backed by FakeRedcap. Never copied from REDCap source. */
final class REDCap
{
    /**
     * The order of the arguments is from the calls cited in docs/research/redcap-platform.md, section 12.
     *
     * @return array<string, array<string, string>>
     */
    public static function getDataDictionary(int $projectId, string $format): array
    {
        if ($format !== 'array') {
            throw new LogicException("The fake has no data dictionary in the format $format.");
        }
        return FakeRedcap::current()->dataDictionary($projectId);
    }

    /**
     * @param list<string>|null $records
     * @param list<string> $fields
     * @return array<string, array<int|string, mixed>>
     */
    public static function getData(int $projectId, string $format, ?array $records, array $fields): array
    {
        if ($format !== 'array' || $records !== null) {
            throw new LogicException('The fake only gives every record, in the format array.');
        }
        return FakeRedcap::current()->data($projectId, $fields);
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    public static function saveData(array $parameters): array
    {
        if (array_keys($parameters) !== ['project_id', 'dataFormat', 'data', 'overwriteBehavior']
            || $parameters['dataFormat'] !== 'array'
        ) {
            throw new LogicException("The fake doesn't know these saveData parameters.");
        }
        return FakeRedcap::current()->saveData($parameters);
    }
}
