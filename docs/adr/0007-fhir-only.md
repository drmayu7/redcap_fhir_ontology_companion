# FHIR only, no native Snowstorm mode

The module talks to terminology servers only through standard FHIR operations. FHIR returns the FSN, PT, status and edition version on Snowstorm, Snowstorm Lite and Ontoserver, and can resolve many codes in one request, so the backfill doesn't need anything else. See [the research](../research/terminology-servers.md).

## Considered Options

- **Snowstorm's native API, first or alongside FHIR.** It works only on full Snowstorm, needs a second address and a branch name, and doesn't say which release answered. Its one advantage is fetching attributes for many concepts at once, so it is worth another look if a later attribute backfill is too slow.
