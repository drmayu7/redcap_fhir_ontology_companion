<?php

namespace DrMayu7\FhirOntologyCompanion;

/**
 * Finds the fields that carry the module's action tags and groups them by Source field.
 *
 * REDCap documents no parser for action tags, so this has its own.
 */
final class TagReader
{
    private const TERM_OF = '@SCT-TERM-OF';
    private const SEMTAG_OF = '@SCT-SEMTAG-OF';
    private const VERSION_OF = '@SCT-VERSION-OF';
    private const TERM_TYPE = '@SCT-TERM-TYPE';

    /** What each tag that names a Source field makes of the field it is on. */
    private const FILLED_FIELDS = [
        self::TERM_OF => 'Term field',
        self::SEMTAG_OF => 'Semantic tag field',
        self::VERSION_OF => 'Version field',
    ];

    /**
     * A Source field with a problem must not be used; one with only warnings still works. The field '' collects tags that don't name a Source field.
     *
     * @param array<string, array<string, mixed>> $dictionary from REDCap::getDataDictionary() in its "array" format
     * @return list<array{
     *     field: string,
     *     filled: list<array{field: string, kind: string, termType: string|null}>,
     *     problems: list<string>,
     *     warnings: list<string>
     * }>
     */
    public static function read(array $dictionary): array
    {
        $sources = [];
        foreach ($dictionary as $name => $field) {
            $tags = self::tags((string) ($field['field_annotation'] ?? ''));
            $problems = self::tagProblems($name, $tags);
            $termType = $tags[self::TERM_TYPE][0] ?? 'PT';

            $links = array_intersect_key($tags, self::FILLED_FIELDS);
            if ($links === [] && isset($tags[self::TERM_TYPE])) {
                $links = [self::TERM_OF => ['']];
            }
            foreach ($links as $tag => $named) {
                foreach (array_unique($named) as $source) {
                    $sources[$source] ??= ['field' => $source, 'filled' => [], 'problems' => []];
                    $sources[$source]['filled'][] = [
                        'field' => $name,
                        'kind' => self::FILLED_FIELDS[$tag],
                        'termType' => $tag === self::TERM_OF && self::isTermType($termType) ? $termType : null,
                    ];
                    array_push($sources[$source]['problems'], ...$problems);
                }
            }
        }

        foreach ($sources as $key => $source) {
            $problems = array_merge($source['problems'], self::sourceProblems($source, $dictionary, $sources));
            $sources[$key]['problems'] = array_values(array_unique($problems));
            $sources[$key]['warnings'] = self::warnings($source, $dictionary);
        }
        return array_values($sources);
    }

    /**
     * @param array<string, list<string>> $tags the tags on one field
     * @return list<string> what is wrong with them, whichever Source field they name
     */
    private static function tagProblems(string $name, array $tags): array
    {
        $links = array_intersect_key($tags, self::FILLED_FIELDS);
        $types = $tags[self::TERM_TYPE] ?? [];
        if ($links === []) {
            return $types === [] ? [] : [$name . ': ' . self::TERM_TYPE . ' needs ' . self::TERM_OF . ' on the same field.'];
        }

        $problems = [];
        foreach ($links as $tag => $named) {
            if (in_array('', $named, true)) {
                $problems[] = "$name: $tag doesn't name a Source field. Write it as $tag=\"field_name\".";
            }
        }
        if (count(array_merge(...array_values($links))) > 1
            || count($types) > 1
            || ($types !== [] && !isset($links[self::TERM_OF]))
        ) {
            $used = [];
            foreach ([self::TERM_OF, self::SEMTAG_OF, self::VERSION_OF, self::TERM_TYPE] as $tag) {
                array_push($used, ...array_fill(0, count($tags[$tag] ?? []), $tag));
            }
            $problems[] = "$name has conflicting tags: " . implode(', ', $used) . '.';
        }
        foreach ($types as $type) {
            if (!self::isTermType($type)) {
                $problems[] = "$name: unknown term type \"$type\". " . self::TERM_TYPE . ' must be "FSN" or "PT".';
            }
        }
        return $problems;
    }

    /**
     * @param array{field: string, filled: list<array{field: string, kind: string}>} $source
     * @param array<string, array<string, mixed>> $dictionary
     * @param array<string, array{field: string, filled: list<array{field: string}>}> $sources
     * @return list<string> what is wrong with a Source field and how its filled fields relate to it
     */
    private static function sourceProblems(array $source, array $dictionary, array $sources): array
    {
        $name = $source['field'];
        if ($name === '') {
            return [];
        }
        if (!isset($dictionary[$name])) {
            return ["This project has no field named $name."];
        }

        $problems = [];
        $form = $dictionary[$name]['form_name'];
        foreach ($source['filled'] as $filled) {
            $filledForm = $dictionary[$filled['field']]['form_name'];
            if ($filled['field'] === $name) {
                $problems[] = "$name is tagged as its own Source field.";
            } elseif ($filledForm !== $form) {
                $problems[] = "{$filled['field']} is on the instrument $filledForm, but $name is on $form. "
                    . 'They must be on the same one.';
            }
        }
        foreach ($sources as $other) {
            if ($other['field'] !== $name && in_array($name, array_column($other['filled'], 'field'), true)) {
                $problems[] = "$name is a filled field" . ($other['field'] === '' ? '' : " of {$other['field']}")
                    . ", so it can't be a Source field.";
            }
        }

        $versions = array_unique(array_column(
            array_filter(
                $source['filled'],
                static fn (array $filled): bool => $filled['kind'] === self::FILLED_FIELDS[self::VERSION_OF]
            ),
            'field'
        ));
        if ($versions === []) {
            $problems[] = "$name has no Version field. Add a field with " . self::VERSION_OF . "=\"$name\".";
        } elseif (count($versions) > 1) {
            $problems[] = "$name has more than one Version field: " . implode(', ', $versions) . '. Keep only one.';
        }
        return $problems;
    }

    /**
     * @param array{field: string, filled: list<array{field: string}>} $source
     * @param array<string, array<string, mixed>> $dictionary
     * @return list<string>
     */
    private static function warnings(array $source, array $dictionary): array
    {
        $name = $source['field'];
        $warnings = [];
        if (isset($dictionary[$name])
            && !str_starts_with((string) ($dictionary[$name]['select_choices_or_calculations'] ?? ''), 'FHIR:')
        ) {
            $warnings[] = "$name isn't set to search the FHIR Ontology Provider. Check that it is the right field.";
        }
        foreach (array_unique(array_column($source['filled'], 'field')) as $filled) {
            $validation = (string) ($dictionary[$filled]['text_validation_type_or_show_slider_number'] ?? '');
            if ($validation !== '') {
                $warnings[] = "$filled has validation ($validation), so REDCap may refuse the text this module writes. "
                    . 'Remove it.';
            }
        }
        return $warnings;
    }

    private static function isTermType(string $type): bool
    {
        return in_array($type, ['FSN', 'PT'], true);
    }

    /**
     * Reads every tag, not only the module's, so that text quoted inside another tag isn't taken for a tag.
     *
     * @return array<string, list<string>> the values given to each tag, by tag name; '' if it has none in quotes
     */
    private static function tags(string $annotation): array
    {
        preg_match_all('/(@[a-z0-9_-]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'))?/i', $annotation, $matches, PREG_SET_ORDER);
        $tags = [];
        foreach ($matches as $match) {
            $tags[strtoupper($match[1])][] = trim(($match[2] ?? '') . ($match[3] ?? ''));
        }
        return $tags;
    }
}
