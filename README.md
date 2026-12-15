# REDCap FHIR Ontology Companion

A REDCap External Module, in planning, that adds features to sites using the
[FHIR Ontology Provider](https://github.com/aehrc/redcap_fhir_ontology_provider) module.

**Status:** nothing to install yet. The design is still being worked out.

## Why a separate module

The FHIR Ontology Provider lets a REDCap field search a FHIR terminology server and store the chosen code. This
project is for features that module doesn't have, so they can be developed without maintaining a modified copy of it.

## First planned feature

**Readable SNOMED CT terms next to the codes:** when a record is saved with a SNOMED CT concept in an ontology field,
fill other fields on the same form with its fully specified name or preferred term, its semantic tag, and the
SNOMED CT release they came from. A daily backfill covers imported records and terminology server outages. The code
stays the true record; the terms are a convenience copy.

Filling SNOMED CT attributes, such as finding site, may follow in a later release.

## Design

- [Glossary](GLOSSARY.md)
- [Design decisions](docs/adr/)
- [Research](docs/research/)

## Relationship to the FHIR Ontology Provider

This is an independent project. It is not affiliated with or endorsed by CSIRO or the Australian e-Health Research
Centre, who maintain the FHIR Ontology Provider.

## Licence

[MIT](LICENSE)
