# REDCap FHIR Ontology Companion

A REDCap External Module, in development, that adds features to sites using the
[FHIR Ontology Provider](https://github.com/aehrc/redcap_fhir_ontology_provider) module.

**Status:** not ready to use. The module checks a project's action tags and can fill missing terms from its project
page, but it doesn't check locks yet, so it can change locked records. It hasn't been tried on a real REDCap.

## Why a separate module

The FHIR Ontology Provider lets a REDCap field search a FHIR terminology server and store the chosen code. This
project is for features that module doesn't have, so they can be developed without maintaining a modified copy of it.

## First planned feature

**Readable SNOMED CT terms next to the codes:** when a record is saved with a SNOMED CT concept in an ontology field,
fill other fields on the same form with its fully specified name or preferred term, its semantic tag, and the
SNOMED CT release they came from. A daily backfill covers imported records and terminology server outages. The code
stays the true record; the terms are a convenience copy.

Filling SNOMED CT attributes, such as finding site, may follow in a later release.

## Installing a development copy

The module needs External Module framework 16 (REDCap 14.6.4 Standard or 15.0.9 LTS) and PHP 8.0 or later.

1. Copy this folder into REDCap's `modules` folder as `fhir_ontology_companion_v0.0.0`. The part before `_v` must stay
   as it is: REDCap uses it to identify the module.
2. Enable **FHIR Ontology Companion** in the Control Center and fill in its settings. The server address, Edition and
   dialect are required.

## Tagging fields

Put an action tag on each field to be filled, naming the Source field: the ontology field that holds the code. The
Source field itself gets no tag.

| Tag | The field holds |
|---|---|
| `@SCT-TERM-OF="dx_snomed"` | The preferred term (PT), or the one chosen with `@SCT-TERM-TYPE` |
| `@SCT-TERM-TYPE="FSN"` or `"PT"` | Goes with `@SCT-TERM-OF`: the fully specified name or the preferred term |
| `@SCT-SEMTAG-OF="dx_snomed"` | The semantic tag, such as "disorder" |
| `@SCT-VERSION-OF="dx_snomed"` | The code the others describe and the Edition version they came from. Every Source field needs exactly one |

All of them must be on the same instrument as the Source field. Values need single or double quotes.

**FHIR Ontology Companion** in the project's left-hand menu lists the linked fields and any setup mistakes. It needs
Project Design and Setup rights.

**Fill missing** on that page looks up each row whose Version field doesn't already record the row's code, then fills
all its fields together. If the lookup fails, the server doesn't know the code, or the Source field holds no SNOMED CT
code, it blanks them, because their old values describe another code. The page that follows lists the codes the server
doesn't know, and the next run tries them again. After three failed requests in a row, lookups pause for 60 seconds in
every project. Each failure is in the module's log, without the code or the record.

So far it:

- reads only codes stored as `code|http://snomed.info/sct`, the provider's default. A row with any other value has its
  filled fields blanked, even if it is a code in another format
- shows its results only once, on the page that follows
- doesn't fill a field that was tagged after its row was filled
- uses only terminology servers that need no sign-in
- skips records that have repeating forms or events
- does all its work in one page load, so try it on small projects first

## Contributing

No REDCap is needed. The tests drive the module through the entry points REDCap calls, with a fake REDCap and a fake
terminology server behind it.

```
composer install
composer test
```

The security scan needs PHP 8.4.3 or later:

```
cd tools/psalm
composer install
composer scan
```

With an older PHP, use `composer install --ignore-platform-reqs` and `composer scan:docker`, which runs the same scan in
Docker.

`tools/behaviour-probe` is a throwaway module that records how REDCap behaves. It is unsafe outside a test REDCap and is
left out of release packages. [Its instructions](tools/behaviour-probe/module/README.md) say how to run it.

Pull request titles and commits follow [Conventional Commits](https://www.conventionalcommits.org/), which the release
notes and version numbers are made from. Never add REDCap source, or stubs copied from it, and use invented codes and
terms in test data ([ADR-0008](docs/adr/0008-no-real-snomed-content-in-the-repo.md)).

## Design

- [Glossary](GLOSSARY.md)
- [Design decisions](docs/adr/)
- [Research](docs/research/)

## Relationship to the FHIR Ontology Provider

This is an independent project. It is not affiliated with or endorsed by CSIRO or the Australian e-Health Research
Centre, who maintain the FHIR Ontology Provider.

## Licence

[MIT](LICENSE)
