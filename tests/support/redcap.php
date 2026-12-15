<?php

declare(strict_types=1);

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;

/** The part of REDCap's own class that the module uses, backed by FakeRedcap. Never copied from REDCap source. */
final class REDCap
{
    /** @return array<string, array<string, string>> */
    public static function getDataDictionary(int $projectId, string $format): array
    {
        if ($format !== 'array') {
            throw new LogicException("The fake has no data dictionary in the format $format.");
        }
        return FakeRedcap::current()->dataDictionary($projectId);
    }
}
