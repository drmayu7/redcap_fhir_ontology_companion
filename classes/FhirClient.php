<?php

namespace DrMayu7\FhirOntologyCompanion;

/**
 * Looks SNOMED CT codes up on the terminology server. It never throws: a failure is an answer too.
 *
 * Call curl functions without a leading backslash, so that the tests can replace them.
 */
final class FhirClient
{
    public const SYSTEM = 'http://snomed.info/sct';
    private const FSN_TYPE = '900000000000003001';

    private string $address;
    private int $timeout;
    private string $version;
    private string $dialect;
    private OutagePause $pause;

    /**
     * @param string $address the FHIR base address
     * @param int $timeout seconds for a whole request. Never 0, which curl takes as no limit
     * @param string $edition the Edition's module ID
     * @param string $release YYYYMMDD, or '' for the server's latest
     * @param string $dialect "en-US" or "en-GB". Never plain "en": Snowstorm can then return a synonym that isn't the PT
     */
    public function __construct(
        string $address,
        int $timeout,
        string $edition,
        string $release,
        string $dialect,
        OutagePause $pause
    ) {
        $this->address = rtrim($address, '/');
        $this->timeout = $timeout;
        $this->version = self::SYSTEM . "/$edition" . ($release === '' ? '' : "/version/$release");
        $this->dialect = $dialect;
        $this->pause = $pause;
    }

    public function lookup(string $code): Lookup
    {
        if ($this->pause->isOn()) {
            return Lookup::failed('lookups are paused for a minute, because three in a row failed');
        }
        $lookup = $this->request($code);
        if ($lookup->error === null || $lookup->notFound) {
            $this->pause->recordAnswer();
        } else {
            $this->pause->recordFailure($lookup->error);
        }
        return $lookup;
    }

    private function request(string $code): Lookup
    {
        $query = http_build_query([
            'system' => self::SYSTEM,
            'code' => $code,
            'version' => $this->version,
            'displayLanguage' => $this->dialect,
        ], '', '&', PHP_QUERY_RFC3986);
        $curl = curl_init($this->address . '/CodeSystem/$lookup?' . $query);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/fhir+json'],
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($curl);
        if (!is_string($body)) {
            // Not curl_error(), whose text can include addresses. This ends up in REDCap's log.
            $reason = curl_strerror(curl_errno($curl));
            return Lookup::failed("the terminology server could not be reached ($reason)");
        }
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $reply = json_decode($body, true);
        if (self::saysNotFound($status, $reply)) {
            return Lookup::notFound();
        }
        if ($status !== 200) {
            return Lookup::failed("the terminology server answered with HTTP status $status");
        }
        return $this->read($reply);
    }

    /**
     * Servers differ in the status they give an unknown code, and a wrong address gives 404 too.
     *
     * @param mixed $reply
     */
    private static function saysNotFound(int $status, $reply): bool
    {
        if (!is_array($reply) || ($reply['resourceType'] ?? null) !== 'OperationOutcome') {
            return false;
        }
        $codes = array_column(self::items($reply['issue'] ?? null), 'code');
        return in_array('not-found', $codes, true) || ($status === 404 && $codes === []);
    }

    /** @param mixed $reply */
    private function read($reply): Lookup
    {
        if (!is_array($reply) || ($reply['resourceType'] ?? null) !== 'Parameters') {
            return Lookup::failed("the terminology server's reply could not be read");
        }

        $version = null;
        $pt = null;
        $designations = [];
        foreach (self::items($reply['parameter'] ?? null) as $parameter) {
            switch ($parameter['name'] ?? null) {
                case 'version':
                    $version = self::text($parameter);
                    break;
                case 'display':
                    $pt = self::text($parameter);
                    break;
                case 'designation':
                    $designations[] = array_column(self::items($parameter['part'] ?? null), null, 'name');
                    break;
            }
        }
        if (preg_match('~^http://snomed\.info/sct/[0-9]+/version/[0-9]{8}$~D', (string) $version) !== 1) {
            return Lookup::failed("the terminology server didn't say which release its answer came from");
        }
        return Lookup::found((string) $version, $this->fsn($designations), $pt);
    }

    /**
     * A concept can have several FSNs, such as one for each language of its Edition.
     *
     * @param list<array<string, array<string, mixed>>> $designations the parts of each, by name
     * @return string|null the first FSN in the dialect, else in any English, else with no language given
     */
    private function fsn(array $designations): ?string
    {
        $found = [];
        foreach ($designations as $parts) {
            $term = self::text($parts['value'] ?? []);
            if (($parts['use']['valueCoding']['code'] ?? null) !== self::FSN_TYPE || $term === null) {
                continue;
            }
            $language = strtolower((string) self::text($parts['language'] ?? []));
            if ($language === strtolower($this->dialect)) {
                $found[0] ??= $term;
            } elseif (preg_match('/^en(-|$)/D', $language) === 1) {
                $found[1] ??= $term;
            } elseif ($language === '') {
                $found[2] ??= $term;
            }
        }
        return $found === [] ? null : $found[min(array_keys($found))];
    }

    /**
     * @param mixed $list
     * @return list<array<string, mixed>>
     */
    private static function items($list): array
    {
        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    /**
     * Servers differ in which value[x] they use for the same item.
     *
     * @param array<string, mixed> $item
     */
    private static function text(array $item): ?string
    {
        foreach ($item as $name => $value) {
            if (str_starts_with((string) $name, 'value') && is_string($value) && trim($value) !== '') {
                return $value;
            }
        }
        return null;
    }
}
