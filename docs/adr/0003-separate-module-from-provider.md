# A separate module with no code dependency on the provider

This is a standalone External Module, not a change to the FHIR Ontology Provider. It relies only on the format of the values the provider stores and on a terminology server, and it keeps its own server settings instead of reading the provider's.

## Considered Options

- **Add the feature to a fork of the provider.** We built this first and dropped it: it means maintaining a modified copy and merging every upstream release into it.
- **Read the provider's settings or call its code.** This saves entering the server address twice, but ties us to the internals of a module we don't control.

## Consequences

- Administrators enter the terminology server details in both modules, and the two can disagree.
- A change to the provider's stored value format can break us without warning, so a contract test checks it against a pinned provider version.
