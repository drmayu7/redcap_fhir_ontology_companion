<?php

namespace DrMayu7\FhirOntologyCompanion;

use ExternalModules\AbstractExternalModule;

require_once __DIR__ . '/classes/Backfill.php';
require_once __DIR__ . '/classes/FhirClient.php';
require_once __DIR__ . '/classes/Lookup.php';
require_once __DIR__ . '/classes/OutagePause.php';
require_once __DIR__ . '/classes/RecordAccess.php';
require_once __DIR__ . '/classes/TagReader.php';

class FhirOntologyCompanion extends AbstractExternalModule
{
    /**
     * Called by REDCap before it saves the module's settings dialog, for the site or for a project.
     *
     * @param array<string, mixed> $settings
     * @return string|null an error for the administrator, in which case REDCap saves nothing
     */
    public function validateSettings($settings)
    {
        if ($this->getProjectId() !== null) {
            return null;
        }
        return self::siteSettingsError($settings);
    }

    /** @param array<string, mixed> $settings */
    private static function siteSettingsError(array $settings): ?string
    {
        $value = static fn (string $key): string => (string) ($settings[$key] ?? '');
        $errors = [];

        if (!self::isServerAddress($value('server-address'))) {
            $errors[] = 'Enter the terminology server address in full, starting with https:// or http://, '
                . 'without a user name, password, ? or #.';
        }
        if (!preg_match('/^([1-9][0-9]*)?$/D', $value('timeout'))) {
            $errors[] = 'Timeout must be a whole number of seconds, 1 or more, or blank for 3 seconds.';
        }
        if (!preg_match('/^[0-9]{6,18}$/D', $value('edition'))) {
            $errors[] = 'Edition must be a SNOMED CT module ID, which has 6 to 18 digits.';
        }
        if ($value('release') !== '' && !self::isReleaseDate($value('release'))) {
            $errors[] = 'SNOMED CT release must be a date written as YYYYMMDD, or blank.';
        }
        // Never plain "en": Snowstorm can then return a synonym that isn't the preferred term.
        if (!in_array($value('dialect'), ['en-US', 'en-GB'], true)) {
            $errors[] = 'Dialect must be US English or GB English.';
        }

        return $errors === [] ? null : implode("\n", $errors);
    }

    /**
     * The current project's Source fields, with the fields that the module's action tags link to them.
     *
     * @return list<array{
     *     field: string,
     *     filled: list<array{field: string, tag: string, termType: string|null}>,
     *     problems: list<string>,
     *     warnings: list<string>
     * }>
     */
    public function taggedSourceFields(): array
    {
        return TagReader::read((array) \REDCap::getDataDictionary((int) $this->getProjectId(), 'array'));
    }

    /**
     * Fills the current project's missing terms.
     *
     * @return array{
     *     filled: int,
     *     alreadyFilled: int,
     *     blanked: int,
     *     unknownCodes: array<int|string, int>,
     *     problems: list<string>
     * } counts of rows, also by code for those the server doesn't know, and what else wasn't filled
     */
    public function fillMissing(): array
    {
        $settings = [];
        foreach (['server-address', 'timeout', 'edition', 'release', 'dialect'] as $key) {
            $settings[$key] = (string) $this->getSystemSetting($key);
        }
        if (self::siteSettingsError($settings) !== null) {
            return ['filled' => 0, 'alreadyFilled' => 0, 'blanked' => 0, 'unknownCodes' => [], 'problems' => [
                "The module's site settings are incomplete or wrong. Ask a REDCap administrator to check them.",
            ]];
        }

        $server = new FhirClient(
            $settings['server-address'],
            // REDCap doesn't reliably apply the default in config.json.
            (int) ($settings['timeout'] ?: 3),
            $settings['edition'],
            $settings['release'],
            $settings['dialect'],
            new OutagePause($this)
        );
        $records = new RecordAccess((int) $this->getProjectId());
        return (new Backfill($records, $server))->run($this->taggedSourceFields());
    }

    private static function isServerAddress(string $address): bool
    {
        // Not FILTER_VALIDATE_URL: it refuses host names with an underscore, which Docker networks often have.
        return preg_match('~^https?://[^/?#@\\\\]+(/[^?#\\\\]*)?$~iD', $address) === 1
            && preg_match('/[^!-~]/', $address) === 0
            && is_string(parse_url($address, PHP_URL_HOST));
    }

    private static function isReleaseDate(string $release): bool
    {
        return preg_match('/^([0-9]{4})([0-9]{2})([0-9]{2})$/D', $release, $date) === 1
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
    }
}
