# A new SNOMED CT release never rewrites existing terms by itself

The scheduled backfill only fills values that are missing or that belong to a different code. Moving existing terms to a newer edition version is a deliberate action by someone in the project. Otherwise a terminology server upgrade would silently change data in every project, including registries that have already reported from it. The cost is that one project can hold terms from several releases; the version field shows which.

All filled fields for one source value come from the same release. If a designer adds a filled field later, the backfill looks it up in the release already recorded on each row, and leaves it blank if the server no longer has that release, until someone runs a refresh. Changing the configured edition, release or dialect likewise affects existing rows only through a refresh.
