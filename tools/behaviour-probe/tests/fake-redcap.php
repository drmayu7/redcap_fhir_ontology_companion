<?php

declare(strict_types=1);

/**
 * A small REDCap for the behaviour probe, written from the public framework docs and never from REDCap source.
 *
 * It is separate from the main module's FakeRedcap because the probe exists to check that fake's assumptions.
 * Where REDCap's behaviour is the open question, the test chooses the answer.
 */

namespace {
    final class FakeSite
    {
        public const PROJECT = 16;
        public const EVENT = 41;
        public const REPEATING_EVENT = 42;

        private const FORMS = [
            'plain' => ['record_id', 'plain_typed', 'plain_written'],
            'repeating' => ['rep_typed', 'rep_written'],
            'visit' => ['visit_typed', 'visit_written'],
        ];

        public static self $current;

        public ExternalModules\AbstractExternalModule $module;
        /** @var array<string, mixed> */
        public array $config;

        // The open questions.
        public bool $savingDataRunsTheHook = false;
        public string $lockedData = 'applied'; // or 'refused' or 'skipped'

        public ?int $projectContext = null;
        public bool $signedIn = true;
        public bool $designRights = true;
        public string $projectStatus = 'DEV';
        /** @var array<string, mixed> */
        public array $settings = [];
        /** @var array<string, mixed> */
        public array $systemSettings = [];
        public ?string $systemSettingRefusal = null; // an open question too
        /** @var array<string, array<mixed>> in the format of REDCap::getData(..., 'array') */
        public array $data = [];
        /** @var array<string, array<string, string>> */
        public array $dataDictionary = [];
        /** @var list<array<string, mixed>> every saveData call */
        public array $saves = [];
        /** @var list<array{event_id: int, form_name: string, instance: int}> */
        public array $lockedForms = [];
        /** @var list<array{arm_id: int}> */
        public array $recordLocks = [];
        /** @var list<array{log_id: int, timestamp: string, message: string, details: string}> */
        public array $log = [];

        public function __construct()
        {
            self::$current = $this;
            $directory = __DIR__ . '/../module';
            $config = (string) file_get_contents("$directory/config.json");
            $this->config = json_decode($config, true, 512, JSON_THROW_ON_ERROR);
            require_once "$directory/BehaviourProbe.php";
            $class = $this->config['namespace'] . '\BehaviourProbe';
            $this->module = new $class();
        }

        /** Calls the save hook with exactly these arguments. */
        public function callSaveHook(mixed ...$arguments): void
        {
            $before = $this->projectContext;
            $this->projectContext = self::PROJECT;
            $this->module->redcap_save_record(...$arguments);
            $this->projectContext = $before;
        }

        /**
         * Opens the module's project page, or submits its form.
         *
         * @param array<string, string> $post
         */
        public function openPage(array $post = []): string
        {
            $this->projectContext = self::PROJECT;
            $module = $this->module;
            $_POST = $post;
            ob_start();
            try {
                require __DIR__ . '/../module/' . $this->config['links']['project'][0]['url'];
            } finally {
                $html = (string) ob_get_clean();
                $_POST = [];
                $this->projectContext = null;
            }
            return $html;
        }

        public function runCrons(): void
        {
            foreach ($this->config['crons'] as $cron) {
                $this->module->{$cron['method']}($cron);
            }
            $this->projectContext = null;
        }

        /** @return list<array<string, mixed>> the details of every log entry with this message, oldest first */
        public function logged(string $message): array
        {
            $entries = array_filter($this->log, static fn (array $entry): bool => $entry['message'] === $message);
            return array_map(
                static fn (array $entry): array => json_decode($entry['details'], true, 512, JSON_THROW_ON_ERROR),
                array_values($entries)
            );
        }

        /** @return array<string, list<string>> */
        public function forms(): array
        {
            return self::FORMS;
        }
    }

    final class REDCap
    {
        /** Returns the whole record, which is more than REDCap would. */
        public static function getData($projectId, $format, $records, $fields, $events)
        {
            return array_intersect_key(FakeSite::$current->data, array_flip($records));
        }

        /** The order of the arguments is from the calls cited in docs/research/redcap-platform.md, section 12. */
        public static function getDataDictionary(int $projectId, string $format): array
        {
            return FakeSite::$current->dataDictionary;
        }

        /** @param array<string, mixed> $parameters */
        public static function saveData(array $parameters)
        {
            $site = FakeSite::$current;
            $site->saves[] = $parameters;
            $locked = $site->lockedForms !== [] || $site->recordLocks !== [];
            if ($locked && $site->lockedData === 'refused') {
                return ['errors' => ['The form is locked.'], 'item_count' => 0];
            }
            if ($locked && $site->lockedData === 'skipped') {
                return ['errors' => [], 'item_count' => 0];
            }
            $data = $parameters['data'];
            if ($parameters['overwriteBehavior'] === 'normal') {
                array_walk_recursive($data, static function (&$value): void {
                    $value = $value === '' ? null : $value;
                });
            }
            $site->data = array_replace_recursive($site->data, self::withoutNulls($data));
            if ($site->savingDataRunsTheHook) {
                $record = (string) array_key_first($data);
                $site->callSaveHook($parameters['project_id'], $record, 'plain', 41, null, null, null, 1);
            }
            return ['errors' => [], 'item_count' => 1];
        }

        /**
         * @param array<mixed> $data
         * @return array<mixed>
         */
        private static function withoutNulls(array $data): array
        {
            $data = array_filter($data, static fn ($value): bool => $value !== null);
            return array_map(static fn ($value) => is_array($value) ? self::withoutNulls($value) : $value, $data);
        }
    }

    final class FakeRows
    {
        /** @param list<array<string, mixed>> $rows */
        public function __construct(private array $rows)
        {
        }

        /** @return array<string, mixed>|null */
        public function fetch_assoc(): ?array
        {
            return array_shift($this->rows);
        }
    }
}

namespace ExternalModules {
    use FakeRows;
    use FakeSite;

    abstract class AbstractExternalModule
    {
        public function getProjectId()
        {
            return FakeSite::$current->projectContext;
        }

        public function isSurveyPage()
        {
            return !FakeSite::$current->signedIn;
        }

        public function getRepeatingForms($eventId = null, $pid = null)
        {
            // The docs don't say what a repeating event gives. This is a guess, so the probe logs the real answer.
            return $eventId === FakeSite::REPEATING_EVENT ? [null] : ['repeating'];
        }

        public function log($message, $parameters = [])
        {
            $site = FakeSite::$current;
            if (!$site->signedIn && !($site->config['enable-no-auth-logging'] ?? false)) {
                throw new \Exception('Logging without a signed-in user needs enable-no-auth-logging.');
            }
            $id = count($site->log) + 1;
            $site->log[] = ['log_id' => $id, 'timestamp' => '2026-01-01 00:00:00', 'message' => $message] + $parameters;
            return $id;
        }

        public function getSystemSetting($key)
        {
            return FakeSite::$current->systemSettings[$key] ?? null;
        }

        public function setSystemSetting($key, $value)
        {
            if (FakeSite::$current->systemSettingRefusal !== null) {
                throw new \Exception(FakeSite::$current->systemSettingRefusal);
            }
            FakeSite::$current->systemSettings[$key] = $value;
        }

        public function getProjectSetting($key, $pid = null)
        {
            return FakeSite::$current->settings[$key] ?? null;
        }

        public function setProjectSetting($key, $value, $pid = null)
        {
            FakeSite::$current->settings[$key] = $value;
        }

        public function removeProjectSetting($key, $pid = null)
        {
            unset(FakeSite::$current->settings[$key]);
        }

        public function getProjectsWithModuleEnabled()
        {
            return [FakeSite::PROJECT];
        }

        public function setProjectId($projectId)
        {
            FakeSite::$current->projectContext = $projectId;
        }

        public function getUser($username = null)
        {
            return new class () {
                public function hasDesignRights($projectId = null)
                {
                    return FakeSite::$current->designRights;
                }
            };
        }

        public function getProject($projectId = null)
        {
            return new class () {
                public function getFormForField($fieldName)
                {
                    foreach (FakeSite::$current->forms() as $form => $fields) {
                        if (in_array($fieldName, $fields, true)) {
                            return $form;
                        }
                    }
                    throw new \Exception("The field $fieldName does not exist.");
                }
            };
        }

        public function queryLogs($sql, $parameters)
        {
            return new FakeRows(array_reverse(FakeSite::$current->log));
        }

        public function removeLogs($whereClause, $parameters)
        {
            FakeSite::$current->log = [];
        }

        public function getProjectStatus($pid = null)
        {
            return FakeSite::$current->projectStatus;
        }

        public function getRecordIdField($pid = null)
        {
            return 'record_id';
        }

        public function getFieldNames($formName, $pid = null)
        {
            return FakeSite::$current->forms()[$formName];
        }

        public function query($sql, $parameters)
        {
            $site = FakeSite::$current;
            return new FakeRows(str_contains($sql, 'redcap_locking_records') ? $site->recordLocks : $site->lockedForms);
        }
    }
}
