# The version field records which code was looked up, and is required

The version field holds the code and the edition version together, for example `233604007|http://snomed.info/sct/900000000000207008/version/20251101`. This is how the module tells a changed code, which must be filled again, from a newer SNOMED CT release, which must not rewrite anything (see [ADR-0005](./0005-no-silent-refresh-to-a-new-release.md)). Every source field needs one; without it the module warns the designer and fills nothing for that source.

## Considered Options

- **Keep the code in REDCap's module logs or settings.** Rejected because it puts codes linked to patients outside the record, where exporting or deleting the record misses them.
- **Compare the stored term with a fresh lookup.** Rejected because a different term could mean either a different code or a newer release.

## Consequences

- When the recorded code matches the source field and nothing is missing, saving a form needs no server request, so the first release has no cache.
- Text typed over a term stays until the code changes or someone runs a refresh.
- Analysts must split the value to get the release on its own.
