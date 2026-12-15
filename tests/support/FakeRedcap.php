<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests\support;

use ExternalModules\AbstractExternalModule;
use LogicException;

/**
 * A REDCap site with this module installed. Tests act on it as a user would, and it calls the module's
 * entry points the way REDCap does.
 *
 * It has one event and no repeating forms yet. Where its behaviour isn't in the public framework docs,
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
        $this->systemSettings = $settings;
        return null;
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

    /** Opens the module's project page and returns its HTML, without REDCap's own header and footer. */
    public function openProjectPage(int $projectId, bool $withDesignRights = true): string
    {
        $module = $this->module;
        $this->projectContext = $projectId;
        $this->userHasDesignRights = $withDesignRights;
        ob_start();
        try {
            require self::MODULE_DIRECTORY . '/' . $this->config['links']['project'][0]['url'];
        } finally {
            $html = (string) ob_get_clean();
            $this->projectContext = null;
            $this->userHasDesignRights = false;
        }
        return $html;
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
