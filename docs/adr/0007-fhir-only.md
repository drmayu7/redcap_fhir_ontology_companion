# FHIR only, one `$lookup` per code

The module talks to terminology servers only through the standard FHIR operation `CodeSystem/$lookup`, one code at a time. It returns the FSN, PT, status and edition version on Snowstorm, Snowstorm Lite and Ontoserver, and saving a form needs it anyway, so the backfill uses the same path. See [the research](../research/terminology-servers.md).

## Considered Options

- **Batches through `ValueSet/$expand`.** This was the plan for the backfill until we tried it on a real Snowstorm server, where a proxy refused every POST to `$expand`. The GET form is no substitute: one unknown code fails the whole batch, inactive codes are left out without an error, and long lists were refused. Other sites may have similar proxies.
- **Snowstorm's native API, first or alongside FHIR.** It works only on full Snowstorm, needs a second address and a branch name, and doesn't say which release answered. Its one advantage is fetching attributes for many concepts at once, so it is worth another look if a later attribute backfill is too slow.

## Consequences

- A backfill's time grows with the number of different codes. Most lookups on the server we tried took 0.1 to 0.25 seconds. If this proves too slow, batching can be added for servers that allow it.
