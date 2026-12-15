# REDCap FHIR Ontology Companion

A REDCap External Module, in planning, that adds features to sites using the
[FHIR Ontology Provider](https://github.com/aehrc/redcap_fhir_ontology_provider) module.

**Status:** nothing to install yet. The design is still being worked out.

## Why a separate module

The FHIR Ontology Provider lets a REDCap field search a FHIR terminology server and store the chosen code. This
project is for features that module doesn't have, so they can be developed without maintaining a modified copy of it.

## First planned feature

**Concept enrichment:** when someone picks a SNOMED CT concept in an ontology field, fill other fields with details
of that concept, such as its fully specified name, preferred term, status and attributes, using the FHIR
`CodeSystem/$lookup` operation.

## Relationship to the FHIR Ontology Provider

This is an independent project. It is not affiliated with or endorsed by CSIRO or the Australian e-Health Research
Centre, who maintain the FHIR Ontology Provider.

## Licence

[MIT](LICENSE)
