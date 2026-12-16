<?php

namespace DrMayu7\FhirOntologyCompanion;

use ExternalModules\AbstractExternalModule;
use Throwable;

/**
 * Stops lookups for a while after several failed requests in a row, so that an outage doesn't slow REDCap. It is kept
 * in system settings, because all projects share the server.
 *
 * Call time() without a leading backslash, so that the tests can replace it.
 */
final class OutagePause
{
    private const FAILURES_ALLOWED = 3;
    private const SECONDS = 60;
    private const FAILURES_KEY = 'failed-lookups-in-a-row';
    private const UNTIL_KEY = 'lookups-paused-until';

    private AbstractExternalModule $module;
    private int $failures;
    private int $until;

    public function __construct(AbstractExternalModule $module)
    {
        $this->module = $module;
        $this->failures = (int) $module->getSystemSetting(self::FAILURES_KEY);
        $this->until = (int) $module->getSystemSetting(self::UNTIL_KEY);
    }

    public function isOn(): bool
    {
        return time() < $this->until;
    }

    /** Only an answer resets the count, so one failure straight after a pause starts another. */
    public function recordAnswer(): void
    {
        if ($this->failures !== 0) {
            $this->failures = 0;
            $this->store(self::FAILURES_KEY, 0);
        }
    }

    /** @param string $reason goes into REDCap's log, so it must not hold credentials or patient data */
    public function recordFailure(string $reason): void
    {
        $this->failures++;
        $this->module->log('Lookup failed', ['reason' => $reason, 'failures in a row' => $this->failures]);
        $this->store(self::FAILURES_KEY, $this->failures);
        if ($this->failures >= self::FAILURES_ALLOWED) {
            $this->until = time() + self::SECONDS;
            $this->store(self::UNTIL_KEY, $this->until);
        }
    }

    private function store(string $key, int $value): void
    {
        try {
            $this->module->setSystemSetting($key, $value);
        } catch (Throwable $error) {
            // The docs don't say whether REDCap lets every user change a system setting. The pause still works in
            // this run.
            $this->module->log('REDCap did not store the outage pause');
        }
    }
}
