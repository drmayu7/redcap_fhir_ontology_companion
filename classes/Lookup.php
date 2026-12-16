<?php

namespace DrMayu7\FhirOntologyCompanion;

/** What the terminology server said about one code. */
final class Lookup
{
    /** Why there is no answer, or null if the concept was found. */
    public ?string $error = null;

    /** Whether the server answered that it doesn't know the code. Then there is an error too. */
    public bool $notFound = false;

    /** The URI of the release that answered. Null only with an error. */
    public ?string $editionVersion = null;

    /** Null if the server didn't supply one. */
    public ?string $fsn = null;

    /** Null if the server didn't supply one. */
    public ?string $pt = null;

    public static function found(string $editionVersion, ?string $fsn, ?string $pt): self
    {
        $lookup = new self();
        $lookup->editionVersion = $editionVersion;
        $lookup->fsn = $fsn;
        $lookup->pt = $pt;
        return $lookup;
    }

    public static function notFound(): self
    {
        $lookup = self::failed("the terminology server doesn't know this code");
        $lookup->notFound = true;
        return $lookup;
    }

    public static function failed(string $error): self
    {
        $lookup = new self();
        $lookup->error = $error;
        return $lookup;
    }

    /** The words in brackets at the end of the FSN. */
    public function semanticTag(): ?string
    {
        return preg_match('/\(([^()]+)\)\s*$/D', (string) $this->fsn, $match) === 1 ? $match[1] : null;
    }
}
