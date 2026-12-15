# The coded value is the record; terms in REDCap are a convenience copy

The code in the source field is the only authoritative value. Terms written next to it are there so people can read records and exports, and they may lag behind a SNOMED CT release. Analysis should join the codes to a pinned SNOMED CT release outside REDCap, so a missing or stale term is an inconvenience and never a data error. This is why a failed lookup may leave a term blank instead of blocking a save.
