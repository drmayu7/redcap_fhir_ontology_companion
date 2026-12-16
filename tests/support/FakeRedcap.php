<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests\support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ExternalModules\AbstractExternalModule;
use LogicException;
use Throwable;

/**
 * A REDCap site with this module installed. Tests act on it as a user would, and it calls the module's
 * entry points the way REDCap does.
 *
 * It has one event. Where its behaviour isn't in the public framework docs,
 * docs/research/redcap-platform.md says what it is based on.
 */
final class FakeRedcap
{
    private const MODULE_DIRECTORY = __DIR__ . '/../..';
    private const EVENT_ID = 1;

    private static ?self $current = null;

    /** @var array<string, mixed> the module's config.json */
    public array $config;

    /** @var array<string, mixed> */
    private array $systemSettings = [];

    /** @var array<int, array<string, array{form: string, annotation: string, choices?: string, validation?: string}>> fields by project and name */
    private array $fields = [];

    /** @var array<int, array<string, array<string, string>>> values by project, record and field */
    private array $records = [];

    /** @var array<int, array<string, array<string, array<int, array<string, string>>>>> values by project, record, form, instance and field */
    private array $repeats = [];

    /** @var list<array<string, mixed>> the parameters of every REDCap::saveData() call */
    private array $saves = [];

    /** @var array<string, string|Throwable> what REDCap::saveData() answers for a record it won't save */
    private array $refusedRecords = [];

    /** @var array<string, string> the error REDCap::saveData() returns for a field it won't save */
    private array $refusedFields = [];

    /** @var list<array{message: string, parameters: array<string, mixed>}> what the module logged */
    private array $log = [];

    private int $now = 1_800_000_000;
    private ?Throwable $settingRefusal = null;
    private AbstractExternalModule $module;
    private ?int $projectContext = null;
    private bool $userHasDesignRights = false;

    public function __construct()
    {
        self::$current = $this;
        $this->config = json_decode(
            (string) file_get_contents(self::MODULE_DIRECTORY . '/config.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        // The last part of the namespace is also the name of the class and its file.
        $parts = explode('\\', $this->config['namespace']);
        $class = end($parts);
        require_once self::MODULE_DIRECTORY . "/$class.php";
        $qualified = $this->config['namespace'] . '\\' . $class;
        $this->module = new $qualified();
    }

    public static function current(): self
    {
        return self::$current ?? throw new LogicException('The test has not created a FakeRedcap.');
    }

    public function projectContext(): ?int
    {
        return $this->projectContext;
    }

    /**
     * Saves the Control Center settings dialog.
     *
     * @param array<string, mixed> $settings
     * @return string|null the error shown to the administrator, in which case nothing was saved
     */
    public function saveSystemSettings(array $settings): ?string
    {
        $error = $this->callModule(null, 'validateSettings', [$settings]);
        if ($error !== null && $error !== '') {
            return $error;
        }
        $this->systemSettings = array_merge($this->systemSettings, $settings);
        return null;
    }

    /** @param mixed $value */
    public function setSystemSetting(string $key, $value): void
    {
        if ($this->settingRefusal !== null) {
            throw $this->settingRefusal;
        }
        $this->systemSettings[$key] = $value;
    }

    /** Makes setSystemSetting throw, as it might for a user who isn't an administrator: the docs don't say. */
    public function refuseSystemSettings(Throwable $refusal): void
    {
        $this->settingRefusal = $refusal;
    }

    public function now(): int
    {
        return $this->now;
    }

    public function wait(int $seconds): void
    {
        $this->now += $seconds;
    }

    /** @param array<string, mixed> $parameters */
    public function log(string $message, array $parameters): int
    {
        foreach (array_keys($parameters) as $name) {
            if (preg_match('/^[a-z0-9 _$-]+$/iD', (string) $name) !== 1) {
                throw new LogicException("REDCap doesn't allow the log parameter name $name.");
            }
        }
        $this->log[] = ['message' => $message, 'parameters' => $parameters];
        return count($this->log);
    }

    /** @return list<array{message: string, parameters: array<string, mixed>}> */
    public function logEntries(): array
    {
        return $this->log;
    }

    /** @return array<string, mixed> */
    public function systemSettings(): array
    {
        return $this->systemSettings;
    }

    /**
     * Saves the module's settings dialog inside a project.
     *
     * @param array<string, mixed> $settings
     */
    public function saveProjectSettings(int $projectId, array $settings): ?string
    {
        return $this->callModule($projectId, 'validateSettings', [$settings]) ?: null;
    }

    /** @param array<string, array{form: string, annotation: string, choices?: string, validation?: string}> $fields */
    public function createProject(int $projectId, array $fields): void
    {
        $this->fields[$projectId] = $fields;
        $this->records[$projectId] = [];
    }

    /**
     * The data dictionary as REDCap::getDataDictionary() gives it.
     *
     * @return array<string, array<string, string>>
     */
    public function dataDictionary(int $projectId): array
    {
        $dictionary = [];
        foreach ($this->fields[$projectId] as $name => $field) {
            $dictionary[$name] = [
                'field_name' => $name,
                'form_name' => $field['form'],
                'field_type' => 'text',
                'select_choices_or_calculations' => $field['choices'] ?? '',
                'text_validation_type_or_show_slider_number' => $field['validation'] ?? '',
                'field_annotation' => $field['annotation'],
            ];
        }
        return $dictionary;
    }

    /**
     * Opens the module's project page, or submits a form on it, and returns its HTML without REDCap's own header and
     * footer. REDCap adds and checks the CSRF token itself on a page like this one.
     *
     * @param array<string, string> $post
     */
    public function openProjectPage(int $projectId, bool $withDesignRights = true, array $post = []): string
    {
        $_POST = $post;
        $module = $this->module;
        $this->projectContext = $projectId;
        $this->userHasDesignRights = $withDesignRights;
        ob_start();
        try {
            require self::MODULE_DIRECTORY . '/' . $this->config['links']['project'][0]['url'];
        } finally {
            $html = (string) ob_get_clean();
            $_POST = [];
            $this->projectContext = null;
            $this->userHasDesignRights = false;
        }
        return $html;
    }

    /** Opens the project page, clicks a button on it and returns the page that follows. */
    public function clickOnProjectPage(int $projectId, string $button): string
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $this->openProjectPage($projectId));
        $found = (new DOMXPath($document))->query(
            "//form[@method='post']//button[@type='submit'][normalize-space()='$button']"
        )->item(0);
        if (!$found instanceof DOMElement) {
            throw new LogicException("The project page has no button $button.");
        }
        return $this->openProjectPage($projectId, true, [$found->getAttribute('name') => $found->getAttribute('value')]);
    }

    public function userHasDesignRights(): bool
    {
        return $this->userHasDesignRights;
    }

    public function enableModuleInProject(int $projectId): void
    {
        $this->callModule($projectId, 'redcap_module_project_enable', [$this->config['version'] ?? 'v0.0.0', $projectId]);
    }

    /** @param array<string, string> $values */
    public function saveForm(int $projectId, string $record, string $form, array $values): void
    {
        foreach (array_keys($values) as $field) {
            if (($this->fields[$projectId][$field]['form'] ?? null) !== $form) {
                throw new LogicException("Project $projectId has no field $field on form $form.");
            }
        }
        $this->records[$projectId][$record] = array_merge($this->records[$projectId][$record] ?? [], $values);
        $this->callModule(
            $projectId,
            'redcap_save_record',
            [$projectId, $record, $form, self::EVENT_ID, null, null, null, 1]
        );
    }

    /**
     * Adds a record the way an import does: REDCap doesn't run the save hook.
     *
     * @param array<string, string> $values
     */
    public function importRecord(int $projectId, string $record, array $values): void
    {
        $this->records[$projectId][$record] = array_merge($this->records[$projectId][$record] ?? [], $values);
    }

    /** @param array<string, string> $values */
    public function importRepeat(int $projectId, string $record, string $form, int $instance, array $values): void
    {
        $this->records[$projectId][$record] ??= [];
        $this->repeats[$projectId][$record][$form][$instance] = $values;
    }

    /** Makes saveData return an error for any call that writes to this field. */
    public function refuseField(string $field, string $error): void
    {
        $this->refusedFields[$field] = $error;
    }

    /** @param string|Throwable $answer an error for saveData to return, or what it throws */
    public function refuseToSave(string $record, $answer): void
    {
        $this->refusedRecords[$record] = $answer;
    }

    /**
     * The records as REDCap::getData() gives them in its "array" format.
     *
     * @param list<string> $fields
     * @return array<string, array<int|string, mixed>>
     */
    public function data(int $projectId, array $fields): array
    {
        $blank = array_fill_keys($fields, '');
        $data = [];
        foreach ($this->records[$projectId] as $record => $values) {
            $data[$record] = [self::EVENT_ID => array_intersect_key($values, $blank) + $blank];
            foreach ($this->repeats[$projectId][$record] ?? [] as $form => $instances) {
                foreach ($instances as $instance => $repeated) {
                    $data[$record]['repeat_instances'][self::EVENT_ID][$form][$instance]
                        = array_intersect_key($repeated, $blank) + $blank;
                }
            }
        }
        return $data;
    }

    /**
     * REDCap::saveData(). One bad value rejects the whole call.
     *
     * @param array<string, mixed> $parameters
     * @return array{errors: list<string>}
     */
    public function saveData(array $parameters): array
    {
        $this->saves[] = $parameters;
        $projectId = $parameters['project_id'];
        $records = $this->records[$projectId];
        foreach ($parameters['data'] as $record => $events) {
            $refused = $this->refusedRecords[$record] ?? null;
            if ($refused instanceof Throwable) {
                throw $refused;
            }
            if ($refused !== null) {
                return ['errors' => [$refused]];
            }
            if (array_keys($events) !== [self::EVENT_ID]) {
                throw new LogicException('The fake saves only its one event, and no repeats.');
            }
            foreach ($events[self::EVENT_ID] as $field => $value) {
                if (!isset($this->fields[$projectId][$field])) {
                    return ['errors' => ["The field $field doesn't exist."]];
                }
                if (isset($this->refusedFields[$field])) {
                    return ['errors' => [$this->refusedFields[$field]]];
                }
                if ($value !== '' || $parameters['overwriteBehavior'] === 'overwrite') {
                    $records[$record][$field] = $value;
                }
            }
        }
        $this->records[$projectId] = $records;
        return ['errors' => []];
    }

    /** @return list<array<string, mixed>> the parameters of every REDCap::saveData() call */
    public function saves(): array
    {
        return $this->saves;
    }

    /** Runs every cron the module declares, once. Crons have no project context. */
    public function runCrons(): void
    {
        foreach ($this->config['crons'] ?? [] as $cron) {
            $this->module->{$cron['method']}($cron);
        }
    }

    /** @return array<string, string> */
    public function record(int $projectId, string $record): array
    {
        return $this->records[$projectId][$record];
    }

    /**
     * @param list<mixed> $arguments
     * @return mixed null when the module doesn't have the method
     */
    private function callModule(?int $projectId, string $method, array $arguments)
    {
        if (!method_exists($this->module, $method)) {
            return null;
        }
        $this->projectContext = $projectId;
        try {
            return $this->module->$method(...$arguments);
        } finally {
            $this->projectContext = null;
        }
    }
}
