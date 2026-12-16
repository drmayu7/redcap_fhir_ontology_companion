<?php

namespace DrMayu7\FhirOntologyCompanion;

/** What one Backfill did, for the project page. */
final class BackfillReport
{
    /** Rows filled. */
    public int $filled = 0;

    /** Rows whose Version field already recorded their code. */
    public int $alreadyFilled = 0;

    /** Rows whose old values were removed, because they described another code and the current one has no answer. */
    public int $blanked = 0;

    /** @var array<int|string, int> rows by code, for codes the server doesn't know. PHP makes most codes integer keys */
    public array $unknownCodes = [];

    /** @var list<string> what else wasn't filled, or only partly */
    public array $problems = [];
}
