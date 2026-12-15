# Coding standards

Rules for reviewing a change. They cover what the tests, Psalm and the PR title check can't.

## Evidence for REDCap behaviour

Code, fake and stub written from the same guess agree with each other even when the guess is wrong.

- Each `REDCap` or External Module method that a fake or stub gains has a public source for its arguments and return
  value: the framework docs, or a published module's code. Methods of the `REDCap` class are listed with their sources in
  `docs/research/redcap-platform.md`, section 12.
- Behaviour with no public source is listed under that file's "Open questions" and in
  `tools/behaviour-probe/module/RESULTS.md`, so that the test on a real REDCap answers it.
- External Module framework methods are sourced by the framework docs linked at the top of
  `docs/research/redcap-platform.md`. Check there before reporting one as unsourced.

## Gaps that a later ticket owns

- When a change falls short of an ADR and an open ticket owns the gap, report it as "owned by #n", and check that the
  README states the limit.
