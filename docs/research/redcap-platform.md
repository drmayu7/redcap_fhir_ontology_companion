# REDCap External Module platform facts

Researched December 2026 for a standalone module on EM framework 16 and PHP 8. It was done without a REDCap instance and without REDCap core source.

**Confidence markers**

- **Confirmed**: stated in Vanderbilt's public framework docs, Repo page, submission survey, review guidelines or licence, or read directly in the named module's code.
- **Likely**: inferred from published modules or other people's test reports. Not stated by Vanderbilt.
- **Unknown**: no usable source found. The open questions and who can answer them are [at the end](#open-questions).

"Framework docs" means [external-module-framework-docs][fw] at commit `abb0976`. Third-party module repositories are *leads about core behaviour*, not authority. Facts from the REDCap changelog are cited by REDCap version. They were read in public institutional copies, which are not linked here because this repo names no sites. Any REDCap administrator can check them in the official changelog.

## Summary

| # | Answer in one line | Confidence |
|---|---|---|
| 1 | Data-entry and survey saves fire `redcap_save_record`. API imports, the Data Import Tool and `saveData` do not, so backfill is needed. | Likely |
| 2 | `saveData` in the hook does not re-enter it. One bad value rejects the whole call. Check locks yourself first. | Likely |
| 3 | Eight parameters, ending in `$repeat_instance`. Do not use its value to decide whether a form repeats. | Likely |
| 4 | Framework 16 needs REDCap 14.6.4 (Standard) or 15.0.9 (LTS). Set the PHP minimum yourself. | Confirmed |
| 5 | Crons have no project context and should do small resumable batches. Project links show only to users with design rights by default. | Confirmed |
| 6 | Settings or EM logs are the safe cache stores. No written rule allows or forbids custom tables. | Likely |
| 7 | Declare tags in `action-tags`. Hyphens and `="value"` are fine. There is no documented parser. | Confirmed |
| 8 | Yes, `element_enum` holds `FHIR:<ValueSet URL>`. The stored value defaults to `code\|system`, not a bare code. | Confirmed |
| 9 | About 65,535 bytes for text and notes fields. Terms over 255 characters should fit. | Likely |
| 10 | Survey, public GitHub release, automated security scan, then review in up to about a week. The submitter must be a current REDCap licensee. | Confirmed |
| 11 | Public CI can run PHPUnit with hand-written stubs plus Psalm taint analysis. REDCap source must never enter this repo. | Confirmed |

## Design consequences

1. The save hook alone will miss imported data. Backfill (cron and page) is a core feature, not an extra.
2. Parse both `code|system` and a bare `code` from the source field.
3. Write each record in its own `saveData` call, inspect `errors`, and skip locked targets before writing.
4. Write only when the term differs from the saved value. This stops any re-entry loop and keeps the Logging page quiet.
5. Accept null hook arguments, because other modules call the hook themselves.
6. Settle who will submit to the Repo early (question 10).

## 1. What fires `redcap_save_record`

| Save route | Fires? | Confidence | Evidence |
|---|---|---|---|
| Data entry form | Yes | Confirmed | Universal use in published modules |
| Survey page | Yes | Likely | Framework docs call `isSurveyPage()` "primarily useful" in this hook ([methods:116][m116]) |
| Partial survey, each page | Yes, before completion | Likely | [Custom-Record-Naming][crn] handles incomplete survey responses in this hook. [universal-validator][uv] reports one call per page |
| API import | No | Likely | [pedigree editor README:741][ped-readme]: REDCap "doesn't run modules for a data import or an API save". A Vanderbilt maintainer thinks the same but wrote "I have not verified this" ([api-sync #4][as4]) |
| Data Import Tool | No | Likely | Same README, [autoschedule README:20][autos], and a live test in [universal-validator][uv] |
| Mobile app sync | Probably not | Likely (weak) | The changelog groups it with API and Data Import Tool imports. No direct test found |
| `REDCap::saveData` | No | Likely | See question 2 |
| `$module->saveData` | Unknown | Unknown | No evidence found for this wrapper separately |
| E-consent | Probably, as a survey save | Likely (weak) | No direct source |
| Double data entry | Unknown | Unknown | Secondary sources say entries are stored as `record--1` and `record--2`. What the hook receives was not found |

- **Conflicting claims.** One small module's README says the hook does not fire on surveys. Some universal-validator text says imports are covered, which its own live test contradicts.
- **`redcap_save_record_changes`** is a newer hook with a `$changes` argument, "triggered when a record is saved, either through data entry or API" ([hooks:59][h59]). It needs **REDCap 17.5.6**, well above the framework 16 minimum. The docs do not say whether the Data Import Tool, the mobile app or `saveData` trigger it.
- **A way to catch imports on older versions.** Vanderbilt's API Sync module polls the project's log table from a cron and remembers the last `log_event_id` it handled ([code][as-log]). This reads core tables, so see the guideline 3a note in question 2.

## 2. Calling `saveData` inside the hook

### Re-entry: does not happen (Likely)

- The pedigree editor's live test found that "neither call re-triggers the hook" for `saveData` and `deleteRecord` ([PR #41][ped41]).
- [html-record-summary][hrs] and [network-canvas][nc] state the same in code comments.
- Vanderbilt's [auto-record-generation][arg] calls the hook itself after saving, which would be pointless if `saveData` did so. It passes a null `$instrument`.
- **Against:** universal-validator's mocks assume re-entry, with no live evidence. Keep a cheap static guard.

### Data shapes (Likely, from working modules)

JSON rows (`dataFormat` of `json` or `json-array`) cover every project type ([example][ped-gw]).

| Project or form | Keys needed besides the target field |
|---|---|
| Classic | record ID field |
| Longitudinal | plus `redcap_event_name` (the unique event name) |
| Repeating instrument | plus `redcap_repeat_instrument` and `redcap_repeat_instance` |
| Repeating event | plus `redcap_repeat_instance`, with a blank `redcap_repeat_instrument` (inferred from the array form below) |

The `array` format uses `[record][event_id][field]`. For repeats it uses `[record]['repeat_instances'][event_id][form][instance][field]`, where `form` is `''` for a repeating event.

```php
$result = \REDCap::saveData([
    'project_id' => $pid, 'dataFormat' => 'json-array',
    'data' => [$row], 'overwriteBehavior' => 'overwrite',
]);
// Always inspect $result['errors'].
```

### Behaviour

| Topic | Finding | Confidence |
|---|---|---|
| Blanks | `normal` ignores blanks. `overwrite` lets a blank clear the saved value, which is needed when the code is cleared. Send only the target field. | Likely ([PR #41][ped41]) |
| Invalid value | `saveData` "refuses a whole batch over one bad value". A target field with validation can therefore fail. | Likely ([PR #41][ped41]) |
| Locked form | Sources disagree. Two say REDCap refuses the save ([network-canvas][nc], [universal-validator][uv]). [One][revisits] says the default would overwrite locked data. Vanderbilt's API Sync passes `removeLockedFields = true` "to allow importing of locked forms/instances" ([code][as-lock]). | Unknown |
| Logging | `dataLogging` defaults to true, and writes appear on the project's Logging page. | Likely ([defaults][hrs], [PR #41][ped41]) |
| User in the log | Not found, for hook, survey or cron. | Unknown |
| `@READONLY` | The changelog for 13.4.6 says server-side checking of `@READONLY` was **removed** because it blocked legitimate saves. So it should not block `saveData`. | Likely |

### Detecting locks

No documented EM method reports lock state. Only `records->lock()` exists ([methods:124][m124]). Published modules query two core tables:

- `redcap_locking_data`: one form, by `project_id`, `record`, `event_id`, `form_name`, `instance` ([Vanderbilt example][cpp]).
- `redcap_locking_records`: the whole record, by `project_id`, `record`, `arm_id` ([network-canvas][nc]).

**Review risk:** [guideline 3a][guidelines] says internal or undocumented functions "should not be used". It does not mention reading core tables. A listed Vanderbilt-owned repo doing so is a precedent, not permission.

## 3. Hook parameters

```php
public function redcap_save_record(
    $project_id, $record, $instrument, $event_id,
    $group_id, $survey_hash, $response_id, $repeat_instance = 1
)
```

**Likely.** The order is the same in many published modules, for example [auto-record-generation][arg], and matches the documented `redcap_save_record_changes` ([hooks:59][h59]). The official page is only inside a REDCap install (Control Center, Plugin, Hook & External Module Documentation).

- **Survey or data entry:** modules treat a null `$survey_hash` as a data-entry save.
- **Non-repeating forms:** `$repeat_instance` is probably 1, since modules default it to 1 and some guard for non-numeric values. The exact value is **Unknown**.
- **Does the form repeat?** An instance of 1 is ambiguous. Use `getRepeatingForms()` ([methods:91][m91]), and write repeat keys only when the form or event really repeats.
- **Logging from a survey (Confirmed):** from framework 11, `$module->log()` in a "non-authenticated context" must be allowed with `"enable-no-auth-logging": true` in `config.json` ([methods:121][m121]). A survey save has no signed-in user, so without the flag the hook can't log its own failures there.

## 4. Versions

**Confirmed** by the [framework version table][versions].

| Framework | First Standard | First LTS | What changed |
|---|---|---|---|
| 14 | 13.7.0 (2023-06-08) | 13.7.3 (2023-06-28) | `getSubSettings()` supports system settings |
| 15 | 14.0.2 (2023-12-14) | 14.0.5 (2023-12-28) | `getProjectsWithModuleEnabled()` includes projects covered by "Enable module on all projects by default" |
| **16** | **14.6.4 (2024-08-29)** | **15.0.9 (2025-01-30)** | Twig 3 is bundled, and modules may not ship their own Twig |
| 17 | 17.0.1 (2026-04-09) | 17.3.5 (2026-07-30) | Not needed here |

- **`redcap-version-min`** is implied by `framework-version`, so it is optional.
- **Choice of framework:** the docs recommend the latest framework supported by the current LTS ([requirements:11][req]). That is now 17. Staying on 16 reaches more installations.
- **PHP minimum** (changelog, Likely): 7.3 from REDCap 13.2.0, **8.0.2 from 15.0.8**, and **8.1.0 from 16.0.5**. REDCap 14.6.4 to 15.0.7 can still run on PHP 7, so declare `php-version-min` in `compatibility`.
- **Errors:** from 14.7.5, module errors are logged in the database, with at most one email per module per hour (changelog, Likely).
- **Older breaking changes that still apply:** parameterised queries are required from framework 4 ([v4][v4]) and CSRF tokens from framework 8 ([v8][v8]).

## 5. Crons, pages and AJAX

**Confirmed**, from [crons.md][crons], [pages.md][pages], [ajax.md][ajax] and [v8.md][v8].

### Crons

- Declare `cron_name`, `cron_description`, `method`, `cron_frequency` and `cron_max_run_time` in `config.json`. Both times are in seconds.
- Crons are registered when the module is enabled or updated.
- There is **no project context**. Loop over `getProjectsWithModuleEnabled()` and call `setProjectId()`. The list leaves out projects that are completed, deleted or in analysis/cleanup.
- `setProjectId()` covers framework methods only. "REDCap core classes are NOT guaranteed to respect this call" ([methods:139][m139]), so pass the project ID to every `REDCap::` call.
- The same cron never overlaps itself until `cron_max_run_time` has passed. Set that above the worst case.
- Each cron *process* gets a 2-hour PHP time limit, shared by all the crons in it.
- The docs recommend a queue with small batches, and say constant heavy work is inappropriate.

**Resumable pattern:** keep a cursor (last record handled) in a project setting, stop after about 50 seconds, and continue on the next run. API Sync uses a 55-second check.

### Pages and AJAX

- Project links are visible only to users with design rights by default. `redcap_module_link_check_display` changes that, and also controls direct URL access ([hooks:54][h54]).
- Declare actions in `auth-ajax-actions` and handle them in `redcap_module_ajax` (REDCap 12.5.9 or later). The framework runs requests one at a time, which suits a batch-by-batch progress page.
- Nearly every POST needs `redcap_csrf_token`. It is added automatically to static forms and jQuery `post()` on pages with REDCap headers. Elsewhere use `getCSRFToken()`.
- Do not list this module's actions in `no-auth-ajax-actions`.

## 6. Where to cache a few thousand rows

| Option | For | Against | Confidence |
|---|---|---|---|
| System or project settings | Documented. Keys need not be declared ([config:21][c21]). One JSON value can hold about 16 MB, as the column is `mediumtext` according to [Vanderbilt's advanced_import][ai] | Whole-value rewrites can race. No per-row query. advanced_import's README says its settings are deleted when the module is disabled at system level | Likely |
| EM logs (`log`, `queryLogs`, `removeLogs`) | Documented for "historical data storage" ([logs.md][logs]). Queryable by parameter | Built as a log, not a cache: no update in place or unique key. Indexes and retention are not documented | Confirmed for use, Unknown for performance |
| Custom table | Real keys and indexes. [SchedulingCalendar][sc] creates one on enable | Needs database rights at install, plus upgrade and clean-up code. Review outcome uncertain | Unknown |

- **Do the rules permit custom tables?** No explicit rule was found either way. [Guideline 3e][guidelines] says data "must be stored only in locations deemed appropriate for that type of data".
- **Suggested default:** settings, one key per concept or per small shard, with a stored timestamp. Keep it behind a small interface so it can move later.
- **An existing core cache:** `redcap_web_service_cache` already holds the label for codes chosen in ontology fields. It is undocumented, and AEHRC notes that labels there go stale ([simple ontology provider][sop]). Do not depend on it.

## 7. Action tags

- **Declaration (Confirmed):** `action-tags` is an array of objects with `tag` and `description`, where HTML is allowed. It only adds the tag to the Action Tags popup ([config:72][c72]).
- **Names (Confirmed):** hyphens are fine. The docs' own example is `@MODULE-ACTION`, and the ontology provider ships `@FHIR-ONTOLOGY-OPTIONS='...'`.
- **Parser (Confirmed absent from the docs):** the framework docs describe no parser. Many modules call core's `Form::getValueInQuotesActionTag`, but it is undocumented, and the docs say modules should not use undocumented methods ([methods:18][m18]).
- **Quoting:** the provider's own regex accepts **single quotes only** ([code][prov-opt]). Users will copy that style, so accept both.

Write a small parser that:

- accepts `"..."` and `'...'`, and spaces around `=`
- checks the tag-name boundary, so `@SCT-TERM-OF` does not match `@SCT-TERM-OF-X`
- reports a missing source field, a self-reference and duplicates on the setup page

Read the annotation from `REDCap::getDataDictionary()` (`field_annotation`). [Section 12](#12-calling-the-redcap-class-and-the-module-framework) shows the call.

## 8. Is the ontology binding visible?

**Confirmed** in the provider's [README:390][prov-390]: the choice is stored "using the syntax `<SERVICE>:<CATEGORY>` inside the `element_enum` column", and here that is `FHIR:<ValueSetUrl>`. The `FHIR` prefix comes from `getServicePrefix()` ([code][prov-pre]).

- **In code:** published modules read `$Proj->metadata[$field]['element_enum']` ([example][ped-gw]).
- **In the data dictionary:** `select_choices_or_calculations` should show the same string. Other tools parse `BIOPORTAL:...` there ([redcapAPI][rapi]). A `FHIR:` export was not seen directly, so this is **Likely**.
- **Other prefixes exist**, such as the separate advanced provider's `ADVFHIR`. Use the binding for a setup warning, not as a hard requirement.

**Stored value (Confirmed, affects the design).** The default is `${CODE}|${SYSTEM}`. A field can override this with `@FHIR-ONTOLOGY-OPTIONS='code-template=${CODE}'` ([README:357][prov-357]). Parse both forms, and check that the system is SNOMED CT when it is present.

## 9. Text and notes length

**Likely:** 65,535 single-byte characters for both types, from one institution's public training FAQ. universal-validator's tests and API Sync's log splitting use the same number, which is the size of a MySQL `TEXT` column. No Vanderbilt statement was found.

- Multi-byte characters use more of the limit.
- Terms over 255 characters should fit. Test one.
- Field validation on the target can still reject a term. Recommend an unvalidated text or notes field.
- Whether `@CHARLIMIT` affects `saveData` is **Unknown**.

## 10. Submitting to the REDCap Repo

**Confirmed** from the [Repo page][repo], the [submission survey][survey], the [review guidelines][guidelines] and the framework docs, unless marked.

### Who may submit

- The Shared Content Agreement in the survey makes the submitter declare: "You are a current licensee of the Research Electronic Data Capture Software". It also includes an indemnity.
- No rule was found that the submitter must be a REDCap administrator.
- Whether an employee may accept this for a licensed institution is a question for that institution and Vanderbilt.

### Requirements

| Area | Requirement |
|---|---|
| Hosting | Public GitHub repo with `LICENSE` and `README`. MIT preferred, Apache 2.0 and GPLv3 accepted |
| Release | A GitHub release whose tag matches the version (`X.Y.Z`, no `v` in the form), and its ZIP URL |
| Dependencies | With Composer, upload a release ZIP that already contains `vendor` |
| Directory prefix | Unique in the Repo, in snake case |
| Security | Automated scan must pass. Parameterised queries, escaped output and rights checks |
| Quality | No fatal errors. Fully tested on a recent REDCap version. Testing in several browsers and with large and small data sets is recommended |
| Support | You state whether you will support it and for how long (1, 2 or 5 years, or a date) |
| REDCap+ | Must not intentionally replicate REDCap+ features at first submission |

### Process

- **Timing:** "often reviewed in a couple of days, please plan for up to week".
- **Updates:** one survey per version. Release notes come from GitHub. Admins must read them before a major-version update.
- **Download:** only REDCap administrators, arriving from their own REDCap.
- **Testing evidence:** the survey asks for declarations, including that the security scan passed. No request for uploaded test reports was found.
- **Modules that depend on another module:** no rule found. State the relationship in the README and make the module work, or fail clearly, without the provider.

## 11. Testing without REDCap source

### Without source (suitable for this public repo)

The provider module already does this ([workflows][prov-ci]):

- plain PHPUnit with fakes for the `REDCap` class and the framework
- a hand-written, signature-only stub file for the framework
- Psalm `--taint-analysis`, failing on tainted findings

It approximates the Repo scan and is not the same scan. It also cannot prove any **Likely** item above.

### With source (a licensed environment only)

- The framework's `ModuleBaseTest` needs `redcap_connect.php`, so it needs a REDCap install ([unit-testing.md][ut]).
- The official scan runs inside REDCap: Control Center, External Modules, Manage, Module Security Scanning ([security.md][sec]).
- [redcap-docker-compose][rdc] gives a local instance, but you supply the REDCap source or Community credentials.
- Community accounts are for administrators registered by partner sites ([community page][comm]).

### Licence limit

The [REDCap terms][terms] say the software and derivative works may not "be distributed to or shared with any third party" (2.1(a)) and limit where it may be installed (2.1(b)). So:

- never commit REDCap source, or stubs copied from it, to this repo
- never put it in CI logs, caches or artifacts
- ask the licence holder before using it on hosted CI runners, even from private secrets

## 12. Calling the `REDCap` class and the module framework

### The `REDCap` class

Its documentation is only inside a REDCap install, so the argument orders below come from Vanderbilt's own published modules (**Likely**). `stubs/external-modules.phpstub` and the fakes in both test suites follow them.

| Call | Seen in |
|---|---|
| `getDataDictionary($projectId, 'array')`, which returns fields keyed by name | [API Sync][as-dict], [Cross-Project Piping][cpp-dict] |
| `getData($projectId, $format, $records, $fields, $events)` | [API Sync][as-get], which passes an empty fifth argument. That it means events is our reading |
| The `array` format of `getData`: `[record][event_id][field]`, with repeats under `[record]['repeat_instances']` | [Cross-Project Piping][cpp-array] |
| `saveData(['project_id' => ..., 'dataFormat' => ..., 'data' => ..., 'overwriteBehavior' => ...])` | [API Sync][as-save] |
| `saveData` returns an array whose `errors` is a list of texts, empty if all was saved | [API Sync][as-save] |

### The module framework

These are **Confirmed** in the framework docs. `tests/MethodSourcesTest.php` fails if the stub or a fake in `tests/support` has a method that neither table lists with a source.

| Call | What the docs say | Source |
|---|---|---|
| `getProjectId()` | The current project ID | [methods:81][m81] |
| `getSystemSetting($key)` | `null` if no value is set | [methods:99][m99] |
| `setSystemSetting($key, $value)` | Shared by all projects. The key need not be in `config.json`. Who may call it is an [open question](#open-questions) | [methods:142][m142] |
| `getUser($username)` | The current user if no name is given. Throws if there is none | [methods:102][m102] |
| `hasDesignRights($projectId)` | On the `User` object. The current project if none is given | [methods:210][m210] |
| `log($message, $parameters)` | Returns the log ID. Parameter names may have only letters, digits, spaces, dashes, underscores and dollar signs. Without a signed-in user it needs `enable-no-auth-logging` | [methods:121][m121] |
| `query($sql, $parameters)` | Returns a `mysqli_result` compatible object. Throws on a query error | [methods:122][m122] |

## Open questions

"Admin" means a REDCap administrator with source access or a test project.

| Question | Who can answer | How |
|---|---|---|
| Do API, Data Import Tool, mobile app and `$module->saveData` writes fire the hook? | Admin | Log every hook call, then try each route |
| What does the hook receive for e-consent and double data entry? | Admin | Same logging module |
| What is `$repeat_instance` on a non-repeating form? | Admin | Same logging module |
| Does `saveData` refuse, skip or overwrite locked data by default? | Admin | Save to a locked form and a locked record, and read `errors` |
| Which user is logged for writes from a survey and a cron? | Admin | Read the Logging page |
| Do `@READONLY` and `@CHARLIMIT` affect `saveData`? | Admin | One test save each |
| Does `getDataDictionary()` show `FHIR:` in `select_choices_or_calculations`? The project page's warning depends on it | Admin | Part D, step 6 of the behaviour probe |
| Can a user who isn't an administrator run code that calls `setSystemSetting`? The outage pause is stored that way; if refused, it lasts only for one run | Admin | Part D, step 7 of the behaviour probe |
| What is the real text length limit? | Admin | Column type, or a 70,000-character save |
| How are EM logs indexed, and are they ever purged? | Admin or Vanderbilt | Schema and framework source |
| Are custom tables, and reads of the locking tables, acceptable in review? | Vanderbilt | Ask the EM framework team before building |
| Which routes trigger `redcap_save_record_changes`? | Vanderbilt | Ask, or test on 17.5.6 or later |
| Who counts as a "current licensee" for submission? | Vanderbilt and the institution | Ask before the first submission |

[fw]: https://github.com/vanderbilt-redcap/external-module-framework-docs/tree/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9
[m18]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L18
[m81]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L81
[m91]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L91
[m99]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L99
[m102]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L102
[m116]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L116
[m121]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L121
[m122]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L122
[m124]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L124
[m139]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L139
[m142]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L142
[m210]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/README.md?plain=1#L210
[h54]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/hooks.md?plain=1#L54
[h59]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/hooks.md?plain=1#L59
[c21]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/config.md?plain=1#L21
[c72]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/config.md?plain=1#L72
[req]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/requirements.md?plain=1#L11
[versions]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/versions/README.md?plain=1#L26-L34
[v4]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/versions/v4.md
[v8]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/versions/v8.md
[crons]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/crons.md
[pages]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/pages.md?plain=1#L13
[ajax]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/ajax.md?plain=1#L13-L19
[logs]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/methods/logs.md?plain=1#L3
[ut]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/unit-testing.md?plain=1#L23
[sec]: https://github.com/vanderbilt-redcap/external-module-framework-docs/blob/abb0976b4d0b5f4b6c2b5b5bfd087e7deafb17c9/security.md?plain=1#L3
[as4]: https://github.com/vanderbilt-redcap/api-sync-module/issues/4
[as-log]: https://github.com/vanderbilt-redcap/api-sync-module/blob/881084ac53353af9b8a11b56be8e6fad07e28cf6/APISyncExternalModule.php#L228-L262
[as-dict]: https://github.com/vanderbilt-redcap/api-sync-module/blob/881084ac53353af9b8a11b56be8e6fad07e28cf6/APISyncExternalModule.php#L219-L226
[as-get]: https://github.com/vanderbilt-redcap/api-sync-module/blob/881084ac53353af9b8a11b56be8e6fad07e28cf6/APISyncExternalModule.php#L402-L408
[as-save]: https://github.com/vanderbilt-redcap/api-sync-module/blob/881084ac53353af9b8a11b56be8e6fad07e28cf6/APISyncExternalModule.php#L1130-L1138
[cpp-dict]: https://github.com/vanderbilt-redcap/cross-project-piping-module/blob/6ab45054149791b439d43f6883c2d99591c0c212/CrossprojectpipingExternalModule.php#L412
[cpp-array]: https://github.com/vanderbilt-redcap/cross-project-piping-module/blob/6ab45054149791b439d43f6883c2d99591c0c212/CrossprojectpipingExternalModule.php#L1056-L1080
[as-lock]: https://github.com/vanderbilt-redcap/api-sync-module/blob/881084ac53353af9b8a11b56be8e6fad07e28cf6/APISyncExternalModule.php#L1398-L1415
[ai]: https://github.com/vanderbilt-redcap/advanced_import/blob/1b9ec2eb190b341dfff035af9f6b3eecc9f14416/app/Helpers/ColumnarDatabase.php#L8-L20
[arg]: https://github.com/vanderbilt-redcap/auto-record-generation/blob/4a0166682ffc8dcf09777bd5e9c20175d3a48e04/AutoRecordGenerationExternalModule.php#L221-L247
[cpp]: https://github.com/vanderbilt-redcap/cross-project-piping-module/blob/6ab45054149791b439d43f6883c2d99591c0c212/CrossprojectpipingExternalModule.php#L342-L347
[hrs]: https://github.com/susom/html-record-summary/blob/0c8fb08618670951c18e46336fc70d13feb3da25/HtmlRecordSummary.php#L136-L165
[nc]: https://github.com/complexdatacollective/network-canvas-monorepo/blob/70c4748a6d1f88f45f5fd4854046c75f948dcba8/apps/redcap-module/module/NetworkCanvasModule.php
[ped-readme]: https://github.com/aehrc/redcap_pedigree_editor/blob/0cde62ad8442e02a7bd770b40a163d32251233e1/README.md?plain=1#L741
[ped-gw]: https://github.com/aehrc/redcap_pedigree_editor/blob/0cde62ad8442e02a7bd770b40a163d32251233e1/classes/RedcapInstrumentGateway.php
[ped41]: https://github.com/aehrc/redcap_pedigree_editor/pull/41
[autos]: https://github.com/lsgs/redcap-autoschedule/blob/d7581ab32ae5f0b109da8adde3fceab66eb48f4b/README.md?plain=1#L20
[uv]: https://github.com/NghaReformer/redcap-universal-validator/tree/a3209a700f7e04c3397ea4f3aa758654fd4fc875
[crn]: https://github.com/Nottingham-CTU/Custom-Record-Naming/blob/HEAD/CustomRecordNaming.php
[revisits]: https://github.com/mvbai-dev/Revisits-REDCap-Module/blob/HEAD/docs/Aenderungen.md
[sc]: https://github.com/uwctri/SchedulingCalendar/blob/HEAD/Scheduling.php
[sop]: https://github.com/aehrc/redcap_simple_ontology_provider/blob/HEAD/SimpleOntologyExternalModule.php
[rapi]: https://github.com/vubiostat/redcapAPI/blob/HEAD/R/exportExternalCoding.R
[prov-390]: https://github.com/aehrc/redcap_fhir_ontology_provider/blob/4327ea7e7850336bcfdc30e4b5935c443c6814de/README.md?plain=1#L390-L391
[prov-357]: https://github.com/aehrc/redcap_fhir_ontology_provider/blob/4327ea7e7850336bcfdc30e4b5935c443c6814de/README.md?plain=1#L357-L370
[prov-pre]: https://github.com/aehrc/redcap_fhir_ontology_provider/blob/4327ea7e7850336bcfdc30e4b5935c443c6814de/FhirOntologyAutocompleteExternalModule.php#L434-L436
[prov-opt]: https://github.com/aehrc/redcap_fhir_ontology_provider/blob/4327ea7e7850336bcfdc30e4b5935c443c6814de/FhirOntologyAutocompleteExternalModule.php#L717
[prov-ci]: https://github.com/aehrc/redcap_fhir_ontology_provider/tree/4327ea7e7850336bcfdc30e4b5935c443c6814de/.github/workflows
[repo]: https://redcap.vumc.org/consortium/modules/
[survey]: https://redcap.vumc.org/surveys/?s=X83KEHJ7EA
[guidelines]: https://redcap.vumc.org/consortium/modules/external_modules_review_guidelines.pdf
[rdc]: https://github.com/123andy/redcap-docker-compose
[comm]: https://projectredcap.org/resources/community/
[terms]: https://projectredcap.org/partners/termsofuse/
