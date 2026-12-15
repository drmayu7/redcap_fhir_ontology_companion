# Read REDCap's locking tables directly

The module never writes to a locked form or record, and doesn't write if it can't find out whether one is locked. REDCap has no documented way for a module to check, and published sources disagree on whether `REDCap::saveData` protects locked data, so we read the core tables `redcap_locking_data` and `redcap_locking_records`. Vanderbilt's own cross-project piping module reads the first of these.

These tables are undocumented and could change, and the Repo review guidelines discourage undocumented functions. Keep the check in one place, and ask Vanderbilt about it before the first submission.
