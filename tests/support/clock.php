<?php

declare(strict_types=1);

/** Replaces time() for the module's code, as curl.php does for curl. Call time() without a leading backslash. */

namespace DrMayu7\FhirOntologyCompanion;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;

function time(): int
{
    return FakeRedcap::current()->now();
}
