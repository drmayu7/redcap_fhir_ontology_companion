# Action tags go on the fields being filled, not on the source field

A field says what fills it, for example `@SCT-TERM-OF="dx_snomed"` on the term field. The source field belongs to the FHIR Ontology Provider and is never tagged or modified by us. All our tags start with `@SCT-`, never `@FHIR-ONTOLOGY-`, so they can't be mistaken for the provider's.

```
dx_snomed           source field, never modified
dx_snomed_term      @SCT-TERM-OF="dx_snomed" @SCT-TERM-TYPE="FSN" @READONLY
dx_snomed_semtag    @SCT-SEMTAG-OF="dx_snomed" @READONLY
dx_snomed_version   @SCT-VERSION-OF="dx_snomed" @READONLY @HIDDEN
```

A filled field must be on the same instrument as its source field, so each repeat of a form fills its own row. Without `@SCT-TERM-TYPE` a term field always holds the PT; no setting changes that, so a copied data dictionary means the same thing everywhere.

## Considered Options

- **One mapping tag on the source field** (`@FHIR-LOOKUP='fsn:dx_fsn, pt:dx_pt'`). Our earlier prototype did this. It needs fewer tags when one source fills many fields, but puts our configuration on another module's field, and nothing on a filled field shows where its value comes from.
- **A per-field settings page.** Rejected because tags travel with the data dictionary when a project is copied or exported.
