# Behaviour Probe

> **UNSAFE. For a test REDCap only.** This module overwrites data on purpose, including locked data. Never install it
> on a production REDCap, or on any REDCap that holds patient data.

REDCap doesn't document everything the FHIR Ontology Companion depends on. This throwaway module records what REDCap
really does. It is never released, and the real module shares no code with it.

You need no knowledge of the code. Work through the steps in order and write the answers in
[RESULTS.md](RESULTS.md).

## What you need

- A **test** REDCap: 14.6.4 or later (Standard), or 15.0.9 or later (LTS), on PHP 8.0 or later, with its cron running.
- Someone who can copy files to that server, and an administrator account to enable the module.
- The FHIR Ontology Provider module, enabled and connected to a terminology server, for one step in Part D. Otherwise
  mark that step "not possible".
- The REDCap Mobile App on a device, if your test REDCap supports it. Otherwise mark that step "not possible".

## Set up

### Install the module

1. Copy this folder into REDCap's `modules` folder and name the copy `redcap_behaviour_probe_v0.0.0`.
2. In the Control Center, open **External Modules > Manage**, choose **Enable a module**, and enable
   **UNSAFE, TEST REDCAP ONLY: Behaviour Probe**.

### Create the test project

1. Create an empty project and leave it in **Development** status. The module refuses to write in any other status.
2. In **Project Setup**, turn on **surveys** and **longitudinal data collection**.
3. In **Data Dictionary**, upload `test-project-dictionary.csv` from this folder. It creates four forms: `plain`,
   `survey_form`, `repeating` and `visit`.
4. In **Define My Events**, make two events in one arm, named `Baseline` and `Visit`. Rename or delete any others.
5. In **Designate Instruments for My Events**, give `Baseline` the forms `plain`, `survey_form` and `repeating`, and
   give `Visit` the form `visit`.
6. In Project Setup, turn on **repeating instruments and events**. For `Baseline` choose **Repeat Instruments** and tick
   `repeating`. For `Visit` choose **Repeat Entire Event**.
7. In the **Online Designer**, enable `survey_form` as a survey, and in its settings show **one section per page**.
8. In **User Rights**, give yourself project design, logging, Data Import Tool, API import, and locking and unlocking
   of both forms and whole records. If you will test the mobile app, add that right too.

### Switch the module on

1. In the project, open **External Modules > Manage** and enable the module if it isn't enabled already.
2. Choose **Configure** and add these five fields, one per row: `plain_written`, `plain_readonly`, `survey_written`,
   `rep_written`, `visit_written`.
3. Open **UNSAFE: Behaviour Probe** in the project's left menu. This is "the probe page" below.

## How to read the log

The probe page lists what the module saw, newest first. Reload it by clicking its link in the left menu, not with the
browser's reload button, which would repeat your last write.

| Entry | Meaning |
|---|---|
| **Save hook called** | REDCap told the module that something was saved. It lists every argument with its type. `null` is REDCap's empty value, `string ""` is an empty text, and `not passed` means the argument was missing. |
| **Write finished** | The module wrote a value. It shows the value before, the value sent, what REDCap returned (including `errors` and `item_count`), the value afterwards, and the locks before and after. |
| **Value read** | The answer to "Only read the value and the locks". |
| **Data dictionary read** | The answer to "Only show how the data dictionary lists the field". |
| **System setting written** | The answer to "Write a system setting". |
| **Write refused** | The project isn't in Development status. |

If a "Write finished" entry shows `exception`, REDCap stopped the write with an error. Note the words of the error, but
leave out anything about your site.

To find a write on REDCap's **Logging** page, look for the text in `value sent`, such as `probe 1a2b3c4d`.

**Before each numbered step below, click "Clear the log"**, so that everything in the log belongs to that step.

## Part A. Saves through REDCap's own pages

For every step, copy the arguments into the results. Then look for a second **Save hook called** entry that says
`during this module's own write: true`. If there is one, the module's own write made the hook run again.

1. **Form that doesn't repeat.** Add a record with the ID `1`. On `plain` in `Baseline`, type in `plain_typed` and
   save. Open the form again to check that `plain_written` was filled.
2. **Repeating form.** In record `1`, save two instances of `repeating`. Check that each has its own `rep_written`.
3. **Repeating event.** In record `1`, save `visit` in `Visit`. Add a second instance of the event on the record's home
   page and save `visit` there. Check that each has its own `visit_written`. `written to` should say
   `row 2 of a repeating event`. If it says anything else, the module didn't recognise the repeating event: note what
   `written to` and `getRepeatingForms for this event` say, and carry on.
4. **Survey.** In record `1`, save `survey_form` once as a normal form, then clear the log. From **Survey options** on
   that form, open the survey, then copy the survey's web address into a **private browser window** so that you aren't
   signed in there. Fill in page one, go to page two, and look at the log **before** you submit. Then submit and look
   again.
5. **Who wrote it, for a survey.** Open the project's **Logging** page. Find the row for the module's write to
   `survey_written` and note what the user column shows.

## Part B. Saves that come from outside

The question is whether **Save hook called** appears at all.

1. **API import.** Request an API token for yourself and open the **API Playground**. Choose **Import Records**, JSON
   format, and send:

   ```json
   [{"record_id": "api-1", "redcap_event_name": "baseline_arm_1", "plain_typed": "imported"}]
   ```

2. **Data Import Tool.** Upload `test-import.csv` from this folder and confirm the import.
3. **Mobile app, if available.** If your REDCap asks for it, turn the mobile app on in Project Setup. Set the project up in
   the app, add a record with the `plain` form filled in, and send it
   back to REDCap.

After each one, check that the new record exists. If it doesn't, the import failed and the step says nothing about
the hook.

## Part C. Locked data

You need the event ID of `Baseline`: open `plain` in record `1` and read the number after `event_id=` in the web address.

On the probe page, "once in each overwrite mode" makes two writes: first `normal`, then `overwrite`. The log shows the
newest first, so `overwrite` is on top.

1. **Not locked, for comparison.** On the probe page enter record `1`, the event ID, instance `1` and field
   `plain_written`. Choose **Write short text** and **Now**. Both writes should succeed. If they don't, fix that first.
2. **Locked form.** Open `plain` in record `1`, tick the lock box at the bottom and save. Clear the log, then repeat the
   write from step 1. Check that `locks before` lists the form. For each mode, note the errors, the `item_count`, the
   value afterwards, and whether `locks after` still lists the form.
3. **Locked record.** Unlock the form. On the record's home page, choose the action that locks the **entire record**.
   Clear the log and repeat the write. `locks before` should now have an entry under `whole record`. Unlock the record
   when you are done.
4. **Saving and locking in one step.** Add a record with the ID `2`. On `plain`, type in `plain_typed`, tick the lock
   box **before the first save**, and save once. If a new record has no lock box, save first, clear the log, change
   `plain_typed`, tick the box and save; say so in the results. In **Save hook called**, is the form listed under `locks`? In **Write
   finished**, was the value stored? Then, on the probe page, choose **Only read the value and the locks** for record
   `2` and field `plain_written`.

## Part D. Other questions

Record `1` must be unlocked.

1. **Who wrote it, for the cron.** On the probe page, enter record `1`, the event ID, instance `1` and field
   `plain_written`. Choose **Write short text** and **From the cron**. Wait a few minutes and open the probe page again
   until the log shows `written from: cron`. Then find the writes on the **Logging** page and note what the user column
   shows.
2. **Read-only field.** On the probe page, write short text to `plain_readonly`, now. Was it stored? Open `plain`, check
   that the field shows the text, and save the form. Part A's settings make the module write there again, so look at the
   new **Write finished** entry for that field too.
3. **Long term in a text field.** In the module's configuration, remove all the chosen fields, so that saving a form only
   logs. Then write 4,096 characters to `plain_written`, now. `value after` should say
   `string of 4096 characters`. Open `plain`, type something in `plain_typed` and save. Choose **Only read the value
   and the locks** to check that it still has 4,096 characters.
4. **Long term in a notes field.** Do the same with `plain_notes`.
5. **Clearing a value.** Write a blank to `plain_written`, now. Compare `value before` and `value after` in each entry. Which
   mode cleared it?
6. **Field that searches the FHIR Ontology Provider.** In the **Online Designer**, add a text field `plain_ontology` to
   `plain`, choose the FHIR Ontology Provider as its ontology service, pick any value set and save. On the probe page,
   enter record `1`, the event ID and field `plain_ontology`, and choose **Only show how the data dictionary lists the
   field**. Does `select_choices_or_calculations` start with `FHIR:`? Then do the same for `plain_readonly`. Does
   `field_annotation` show `@READONLY`?
7. **System settings.** Sign in as a user who has Project Design and Setup rights in the test project but isn't an
   administrator. On the probe page, click **Write a system setting**. Does the log say `"stored": true`, or give an
   error?

## When you finish

1. Check [RESULTS.md](RESULTS.md) against the privacy note at its top before you share it. Never share the log itself.
2. Clear the log, delete the test project and your API token, disable the module in the Control Center and delete its
   folder.
