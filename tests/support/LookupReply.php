<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests\support;

/**
 * Successful $lookup replies in each server's format, as docs/research/terminology-servers.md, section 2, describes
 * them. Pass only invented codes and terms (ADR-0008).
 */
final class LookupReply
{
    public const FSN = '900000000000003001';
    public const SYNONYM = '900000000000013009';

    /**
     * Snowstorm 11 and 12: status only as a property, and "value" in most property parts.
     *
     * @param list<array{string|null, string, string}> $designations language, type and term
     */
    public static function snowstorm(
        ?string $display,
        array $designations,
        ?string $version,
        bool $inactive = false
    ): string {
        return self::json([
            ['name' => 'code', 'valueCode' => '19999999103'],
            ['name' => 'display', 'valueString' => $display],
            ['name' => 'name', 'valueString' => 'Invented Edition'],
            ['name' => 'system', 'valueString' => 'http://snomed.info/sct'],
            ['name' => 'version', 'valueString' => $version],
            self::property('inactive', ['name' => 'value', 'valueBoolean' => $inactive]),
            self::property('moduleId', ['name' => 'valueString', 'valueString' => '900000000000207008']),
        ], $designations);
    }

    /**
     * Snowstorm 8 to 10: a top-level "inactive", and booleans written as strings.
     *
     * @param list<array{string|null, string, string}> $designations
     */
    public static function olderSnowstorm(string $display, array $designations, string $version, bool $inactive): string
    {
        return self::json([
            ['name' => 'display', 'valueString' => $display],
            ['name' => 'version', 'valueString' => $version],
            ['name' => 'inactive', 'valueBoolean' => $inactive],
            self::property('inactive', ['name' => 'valueBoolean', 'valueString' => $inactive ? 'true' : 'false']),
        ], $designations);
    }

    /**
     * Snowstorm Lite 3.
     *
     * @param list<array{string|null, string, string}> $designations
     */
    public static function snowstormLite(string $display, array $designations, string $version, bool $inactive): string
    {
        return self::json([
            ['name' => 'system', 'valueUri' => 'http://snomed.info/sct'],
            ['name' => 'version', 'valueString' => $version],
            ['name' => 'display', 'valueString' => $display],
            self::property('inactive', ['name' => 'value', 'valueBoolean' => $inactive]),
        ], $designations);
    }

    /**
     * Ontoserver 6: designations come first.
     *
     * @param list<array{string|null, string, string}> $designations
     */
    public static function ontoserver(string $display, array $designations, string $version, bool $inactive): string
    {
        $reply = json_decode(self::json([
            ['name' => 'name', 'valueString' => 'Invented Edition'],
            ['name' => 'version', 'valueString' => $version],
            ['name' => 'display', 'valueString' => $display],
            self::property('inactive', ['name' => 'value', 'valueBoolean' => $inactive]),
        ], $designations), true);
        $reply['parameter'] = array_reverse($reply['parameter']);
        return (string) json_encode($reply);
    }

    /**
     * @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    private static function property(string $code, array $value): array
    {
        return ['name' => 'property', 'part' => [['name' => 'code', 'valueCode' => $code], $value]];
    }

    /**
     * @param list<array<string, mixed>> $parameters those with a null value are left out
     * @param list<array{string|null, string, string}> $designations
     */
    private static function json(array $parameters, array $designations): string
    {
        $parameters = array_values(array_filter(
            $parameters,
            static fn (array $parameter): bool => !in_array(null, $parameter, true)
        ));
        foreach ($designations as [$language, $type, $term]) {
            $parts = $language === null ? [] : [['name' => 'language', 'valueCode' => $language]];
            $parts[] = ['name' => 'use', 'valueCoding' => ['system' => 'http://snomed.info/sct', 'code' => $type]];
            $parts[] = ['name' => 'value', 'valueString' => $term];
            $parameters[] = ['name' => 'designation', 'part' => $parts];
        }
        return json_encode(['resourceType' => 'Parameters', 'parameter' => $parameters], JSON_THROW_ON_ERROR);
    }
}
