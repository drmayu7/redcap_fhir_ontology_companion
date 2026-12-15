# REDCap FHIR Ontology Companion

A REDCap External Module that keeps readable SNOMED CT details next to the codes that the FHIR Ontology Provider stores.

## Language

### Fields

**Source field**:
A REDCap field, searched through the FHIR Ontology Provider, that holds a **Coded value**. It is never modified by this module.
_Avoid_: Ontology field, provider field, code field

**Coded value**:
The text stored in a **Source field** that identifies one concept. It is the true record of what was chosen.
_Avoid_: Answer, selection

**Term field**:
A REDCap field that holds a copy of the **FSN** or **PT** for the concept in its **Source field**.
_Avoid_: Label field, display field

**Version field**:
A REDCap field that records which concept code the other **Filled fields** describe and the **Edition version** they were taken from. Every **Source field** has exactly one.

**Semantic tag field**:
A REDCap field that holds the **Semantic tag** for the concept in its **Source field**.

**Filled field**:
Any field this module writes to: a **Term field**, **Semantic tag field** or **Version field**. Its content belongs to the module.
_Avoid_: Target field, output field

### SNOMED CT

**FSN**:
The fully specified name of a concept: its unambiguous description, ending in a **Semantic tag**.
_Avoid_: Full name, long name

**Semantic tag**:
The words in brackets at the end of an **FSN** that say what kind of concept it is, such as "disorder" or "procedure".
_Avoid_: Category, type, hierarchy

**PT**:
The preferred term of a concept: the synonym marked as preferred in the chosen language reference set.
_Avoid_: Display, label, short name

**Edition**:
A published SNOMED CT content set, such as the International Edition or a national one, identified by its module.

**Release**:
One dated publication of an **Edition**, written as `YYYYMMDD`, for example `20251101`.
_Avoid_: Branch

**Edition version**:
The URI that names one **Release** of one **Edition**, of the form `http://snomed.info/sct/{module}/version/{yyyymmdd}`.
_Avoid_: Branch

### Operations

**Backfill**:
Filling **Filled fields** that are missing or describe a different code, in records that already exist, apart from any user saving a form.
_Avoid_: Sync, migration, re-enrichment

**Refresh**:
Deliberately replacing **Filled fields** whose code has not changed with values from the **Edition version** and language the project is now set to use. A **Backfill** never does this.
_Avoid_: Update, upgrade
