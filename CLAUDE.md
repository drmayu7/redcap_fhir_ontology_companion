## Agent skills

### Issue tracker

Issues and specs live in GitHub Issues on `drmayu7/redcap_fhir_ontology_companion` (public), via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

The five default labels: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

### Platform research

Before calling or faking a REDCap or terminology server API, list the headings with `grep -n '^## ' docs/research/*.md` and read only the sections you need. Start with section 12 of `redcap-platform.md` for `REDCap` class and module framework calls, and section 2 of `terminology-servers.md` for `$lookup`.

### Review rules

Reviewers check a diff against `CODING_STANDARDS.md`.

### Domain docs

Single-context: `GLOSSARY.md` and `docs/adr/` at the repo root. See `docs/agents/domain.md`.
