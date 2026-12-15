<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;
use PHPUnit\Framework\TestCase;

final class SiteSettingsTest extends TestCase
{
    private const VALID = [
        'server-address' => 'https://terminology.example.org/fhir',
        'timeout' => '3',
        'edition' => '900000000000207008',
        'release' => '20251101',
        'dialect' => 'en-GB',
    ];

    public function testOffersTheSiteSettings(): void
    {
        $settings = array_column((new FakeRedcap())->config['system-settings'] ?? [], null, 'key');

        self::assertSame(array_keys(self::VALID), array_keys($settings));
        self::assertSame('3', $settings['timeout']['default']);
        self::assertSame(
            ['server-address', 'edition', 'dialect'],
            array_keys(array_filter($settings, static fn (array $setting): bool => $setting['required']))
        );
        self::assertSame(['en-US', 'en-GB'], array_column($settings['dialect']['choices'], 'value'));
    }

    /**
     * @dataProvider usableSettings
     * @param array<string, string|null> $changes
     */
    public function testSavesUsableSettings(array $changes): void
    {
        $redcap = new FakeRedcap();
        $settings = array_merge(self::VALID, $changes);

        self::assertNull($redcap->saveSystemSettings($settings));
        self::assertSame($settings, $redcap->systemSettings());
    }

    /** @return array<string, array{array<string, string|null>}> */
    public function usableSettings(): array
    {
        return [
            'everything filled in' => [[]],
            'optional settings blank' => [['timeout' => '', 'release' => '']],
            'optional settings never set' => [['timeout' => null, 'release' => null]],
            'US English' => [['dialect' => 'en-US']],
            'a server on the local network' => [['server-address' => 'http://snowstorm:8080/fhir/']],
            'a host name with an underscore' => [['server-address' => 'http://snowstorm_lite:8080/fhir']],
        ];
    }

    /**
     * @dataProvider unusableSettings
     * @param array<string, string|null> $changes
     */
    public function testRefusesUnusableSettingsAndNamesTheSetting(array $changes, string $named): void
    {
        $redcap = new FakeRedcap();

        $error = $redcap->saveSystemSettings(array_merge(self::VALID, $changes));

        self::assertNotNull($error);
        self::assertStringContainsString($named, $error);
        self::assertSame([], $redcap->systemSettings());
    }

    /** @return array<string, array{array<string, string|null>, string}> */
    public function unusableSettings(): array
    {
        return [
            'no server address' => [['server-address' => ''], 'server address'],
            'server address without http' => [['server-address' => 'terminology.example.org/fhir'], 'server address'],
            'server address of another kind' => [['server-address' => 'file:///etc/passwd'], 'server address'],
            'password in the server address' => [['server-address' => 'https://me:secret@example.org/fhir'], 'server address'],
            'server address without a host' => [['server-address' => 'https:///fhir'], 'server address'],
            'space after the server address' => [['server-address' => 'https://example.org/fhir '], 'server address'],
            'backslash in the server address' => [['server-address' => 'https://example.org\\fhir'], 'server address'],
            'query in the server address' => [['server-address' => 'https://example.org/fhir?a=b'], 'server address'],
            'timeout of zero, which means no limit' => [['timeout' => '0'], 'Timeout'],
            'timeout in words' => [['timeout' => 'three'], 'Timeout'],
            'no Edition' => [['edition' => null], 'Edition'],
            'Edition by name' => [['edition' => 'International'], 'Edition'],
            'release that is not a date' => [['release' => '20251301'], 'release'],
            'release with dashes' => [['release' => '2025-11-01'], 'release'],
            'no dialect' => [['dialect' => ''], 'Dialect'],
            'plain English' => [['dialect' => 'en'], 'Dialect'],
        ];
    }

    public function testNamesEveryUnusableSettingAtOnce(): void
    {
        $error = (string) (new FakeRedcap())->saveSystemSettings(
            array_merge(self::VALID, ['edition' => '', 'dialect' => ''])
        );

        self::assertStringContainsString('Edition', $error);
        self::assertStringContainsString('Dialect', $error);
    }

    public function testDoesNotAskForSiteSettingsInAProject(): void
    {
        self::assertNull((new FakeRedcap())->saveProjectSettings(7, []));
    }
}
