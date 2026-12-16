# Behaviour Probe results

Copy this file, fill it in by following [README.md](README.md), and post it on the issue that asked for the test.

> **That issue is public.** Don't name the site, the server, its REDCap version or patch status, or any person. Give no
> user names, web addresses, survey hashes or record data. Don't paste the log or screenshots. For arguments, write the
> type and, where it is safe, the value, such as `integer 1`, `string "1"` or `null`.

Answer every row, or write "not possible" and why.

## A. Saves through REDCap's own pages

Type of each argument. For `survey_hash` and `response_id`, give only the type, or `null`.

| Argument | 1. Not repeating | 2. Repeating form, second instance | 3. Repeating event, second instance | 4. Survey, page one | 4. Survey, submitted |
|---|---|---|---|---|---|
| project_id (type only) | | | | | |
| record | | | | | |
| instrument | | | | | |
| event_id (type only) | | | | | |
| group_id (type only) | | | | | |
| survey_hash (type only) | | | | | |
| response_id (type only) | | | | | |
| repeat_instance | | | | | |
| Any argument missing or extra? | | | | | |

| Question | 1. Not repeating | 2. Repeating form | 3. Repeating event | 4. Survey |
|---|---|---|---|---|
| How many **Save hook called** entries per save, not counting the module's own writes? | | | | |
| Did the module's own write run the hook again? | | | | |
| Was the written value stored in the right row? | | | | |
| `written to` | | | | |
| `getRepeatingForms for this event` | | | | |
| `on a survey page` | | | | |

| Question | Answer |
|---|---|
| 5. For a write from a survey, what does the Logging page show as the user? (The signed-in user / a fixed word, which one / blank) | |

## B. Saves that come from outside

| Route | Was the record saved? | Did the hook run? | If so, what differs from A1? |
|---|---|---|---|
| 1. API import | | | |
| 2. Data Import Tool | | | |
| 3. Mobile app | | | |

## C. Locked data

| Target | Mode | `errors` and `warnings` returned | `item_count` | Is the value after what was sent? | Still locked afterwards? |
|---|---|---|---|---|---|
| 1. Not locked | normal | | | | (not locked) |
| 1. Not locked | overwrite | | | | (not locked) |
| 2. Locked form | normal | | | | |
| 2. Locked form | overwrite | | | | |
| 3. Locked record | normal | | | | |
| 3. Locked record | overwrite | | | | |

| Question | Answer |
|---|---|
| 2. Did `locks before` list the locked form? | |
| 3. Did `locks before` list the locked record? Under `whole record`, `forms` or both? | |
| 4. Saving and locking in one step: was the form listed under `locks` when the hook ran? | |
| 4. Was the form locked on its first save, or on a later one? | |
| 4. Was the module's write from inside the hook stored? Any errors? | |
| 4. Was the form listed under `locks` when read afterwards? | |

## D. Other questions

| Question | Answer |
|---|---|
| 1. For a write from the cron, what does the Logging page show as the user? | |
| 2. Was the write to the `@READONLY` field stored, from the page and from the hook? Any errors? | |
| 2. Did the value survive saving the form? | |
| 3. Text field: were all 4,096 characters stored? Any errors? | |
| 3. Text field: were they all still there after saving the form? | |
| 4. Notes field: were all 4,096 characters stored? Any errors? | |
| 4. Notes field: were they all still there after saving the form? | |
| 5. Which overwrite mode cleared the value? | |
| 6. What does `select_choices_or_calculations` start with for `plain_ontology`? Give only the part up to the first colon. | |
| 6. Did `field_annotation` show `@READONLY` for `plain_readonly`? | |
| 7. Was the system setting stored for a user who isn't an administrator? Any error? | |

## Anything else that surprised you

Keep it free of site details and patient data.
