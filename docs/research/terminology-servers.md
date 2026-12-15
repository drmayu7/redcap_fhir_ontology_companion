# Terminology server facts

Research date: 2026-12-15. Purpose: turn a stored SNOMED CT concept id into its FSN or PT, and later into attributes.

**Method.** Source was read at pinned tags: Snowstorm `7.9.3`, `8.3.0`, `9.2.0`, `10.12.2`, `11.0.0`, `12.0.1` (current), and Snowstorm Lite `3.0.0` (current). Ontoserver is closed source, so its facts come from the 6.32.3 docs and eight GET requests to the public `tx.ontoserver.csiro.au` (reported version 6.32.3). No POST was sent to any server, and no Snowstorm or Lite instance was run. Recorded `$lookup` responses from a sibling REDCap module were also checked ("local fixtures": 9 Snowstorm successes, 2 Snowstorm 404s, 1 abridged Ontoserver sample).

**Markers.** *Confirmed* = read in a primary source or seen in a live response. *Likely* = inferred from source, not run. *Unknown* = not determined.

**Update, 2026-12-15: live check.** Section 3's batch request was later tried on a Snowstorm 12.0.1 server behind a caching proxy. The proxy refused it. See [Live check](#live-check-of-the-batch-request). The first release therefore uses single `$lookup` requests ([ADR-0007](../adr/0007-fhir-only.md)).

## Summary

| # | Question | Short answer |
|---|---|---|
| 1 | Native Snowstorm API | Stable shape from 7 to 12. 10,000 ids per request, default page 50. Unknown ids are silently omitted. The base path and exposure vary by deployment. |
| 2 | FHIR `$lookup` | Gives PT, FSN, status and edition URI on all three servers. `display` is the PT only if the language is asked for correctly. |
| 3 | Batching over FHIR | Servers support POST `ValueSet/$expand` with an inline concept list, **but a proxy in front of the server can refuse it**, as in the live check. Bundle batch is not portable. |
| 4 | Editions and versions | `GET CodeSystem?url=http://snomed.info/sct` works on all three. |
| 5 | Term facts | **The term limit rose from 255 to 4,096 characters in July 2026.** No pipe is allowed. Semicolons do occur. A concept can have several active FSNs. |
| 6 | Licensing | Storing terms in records fits the affiliate licence. Publishing responses in an MIT repository is not clearly covered, so use synthetic fixtures. |
| 7 | Is one `$lookup` enough? | Yes for FSN, PT, status and version. Attributes need `normalForm` parsing. |

**Design conclusion.** FHIR alone is sufficient for FSN and PT, including a backfill of thousands of codes, which the first release does with single `$lookup` requests. Native mode does not earn its place in a first release. Its one real advantage is fetching relationships for many concepts in one call on full Snowstorm, which only matters for a large attribute backfill.

## 1. Snowstorm native API

**Response shape. Confirmed.** `GET /{branch}/concepts?conceptIds=a,b,c` returns a page object:

```json
{"items": [{"conceptId": "…", "active": true, "definitionStatus": "PRIMITIVE", "moduleId": "…",
            "effectiveTime": "20020131", "fsn": {"term": "…", "lang": "en"},
            "pt": {"term": "…", "lang": "en"}, "id": "…"}],
 "total": 1, "limit": 50, "offset": 0}
```

- Field list and order: [`ConceptMini.java`][mini]. Null fields are left out of the JSON.
- The response does not state the edition or release. That comes from the branch used, or from `/codesystems`.

**Differences between major versions. Confirmed** for the items checked. The `ConceptMini` field list, the `conceptIds` parameter, the default limit of 50, the 10,000 ceiling and `POST /{branch}/concepts/search` are the same at all ten tags sampled from 7.9.3 to 12.0.1. Two changes matter at the edges:

- The explicit "over 10k" id check is present at 8.3.0 and absent at 7.9.3.
- From 12.0.0 an unrecognised `Accept-Language` falls back to the default ([CHANGELOG][cl], MAINT-3138). Behaviour before that was not traced.

**Limits. Confirmed.**

| Limit | Value | Source |
|---|---|---|
| Default page | 50. Asking for 100 ids without `limit=100` returns only 50 | [`ConceptController.java` L152][cc] |
| Maximum `offset + limit` | 10,000, otherwise an error | [`ControllerHelper.java` L290-298][ch] |
| Maximum ids | 10,000 ("too costly" above that) | [`ConceptService.java` L382-384][cs] |
| `offset` | Must be a multiple of `limit` | `ControllerHelper.java` L128 |

GET is also bounded by URL length. Snowstorm sets no override, so the embedded server's default header limit applies. A few hundred ids per GET is a sensible ceiling (*Likely*; not tested).

**POST alternative. Confirmed.** `POST /{branch}/concepts/search` takes the same fields as JSON, including `conceptIds` and `limit` ([L267][cc]). **It is blocked when Snowstorm runs in read-only mode**: that mode denies every POST outside `/fhir` and two ECL utilities, and the optional setting re-enables only `bulk-load` ([`SecurityAndUriConfig.java` L160-204][sec]).

**Language. Confirmed.** Use `Accept-Language: en-X-900000000000509007` (US) or `en-X-900000000000508004` (GB). The parser also takes `en`, `en-gb` and `en-gb-x-{refset}` ([L39-44][ch]). The native endpoints always append US English, GB English, then any English as fallbacks, so `pt` is rarely empty.

**Inactive concepts. Confirmed.** Returned with `"active": false` unless `activeFilter=true` is sent. `activeFilter=false` cannot be combined with ECL.

**Unknown ids. Confirmed.** In the list call they are simply missing, with no error. Compare the ids returned with the ids sent. `GET /{branch}/concepts/{id}` returns 404 with "Concept not found".

**Base path and exposure.**

- *Confirmed*: in the application itself native is at `/` and FHIR at `/fhir`. The project's own proxy example publishes them as `/snomed` and `/fhir` ([nginx-setup.md][nginx]). The native base therefore cannot be derived from the FHIR base; it would need its own setting.
- *Confirmed*: native also needs a branch path (for example `MAIN` or `MAIN/SNOMEDCT-XX`), which FHIR does not.
- *Unknown*: how often secured deployments expose the native API. No source measures this. The docs describe read-only mode and role-based access ([security-configuration.md][secdoc]). Because the proxy rules are separate, a site can publish `/fhir` only.

## 2. FHIR `CodeSystem/$lookup`

### What `display` contains

FHIR R4 calls it "the preferred display for this concept" ([operation page][lookup]). The SNOMED page says the best display is the preferred term for the language or dialect ([R4][r4sct], [THO][tho]).

| Server | Behaviour | Marker |
|---|---|---|
| Snowstorm 7 to 12 | `displayLanguage` first, then `Accept-Language`, then US English. Only the **first** language in the list is used; there is no fallback | Confirmed, [`FHIRHelper.java` L304-336][fh] |
| Snowstorm Lite | `displayLanguage`, else `Accept-Language`, then default English, then any preferred synonym | Confirmed, [`FHIRConcept.java` L160-177][lc] |
| Ontoserver | PT in both live lookups made with no language. `displayLanguage` is documented for `$expand`; its effect on `$lookup` was not tested | Confirmed / Unknown |

**Two Snowstorm traps. Confirmed in source, not run.**

1. **A bare `en` can return the wrong term.** With a language code and no dialect, the check accepts any active English description ([`Description.java` L511-518][desc]). `display` is then the first English synonym found, not necessarily the PT. Send a dialect (`en-US`, `en-GB`) or no language at all. Never send `en`.
2. **`display` can be missing.** If no synonym is preferred in the first requested dialect, the method returns null. This can affect extension concepts that have no US English entry.

All 9 successful Snowstorm fixtures, requested with no language, have `display` equal to the US preferred synonym.

### Getting the FSN

Read the `designation` whose `use.code` is `900000000000003001` (system `http://snomed.info/sct`). This works on all three servers. **Confirmed.**

- Snowstorm emits every active description as a designation, whatever `property` says ([`HapiParametersMapper.java` L187-194][map]).
- Lite emits all stored descriptions ([`FHIRConcept.java` L93-112][lc]).
- Ontoserver documents FSN and synonym designations on successful SNOMED lookups ([docs][onto-cs]). The FSN appeared both with default properties and with `property=designation`. Add `property=designation` whenever any `property` is sent.

**Always present?** RF2 requires at least one active FSN per concept ([description file spec][descfile]), and it was present in every successful response seen, including an inactive concept. FHIR itself makes `designation` optional (0..*). Treat a missing FSN as "not supplied", never as blank.

### Other output

| | Snowstorm 8 to 10 | Snowstorm 11 and 12 | Snowstorm Lite 3 | Ontoserver 6 |
|---|---|---|---|---|
| Inactive concept | Returned | Returned | Returned | Returned |
| Status location | Top-level `inactive`; property too if requested | **Property only** | Property only | Property only |
| Property value part name | `valueString`, `value`, or `valueBoolean` holding a string | `value`, but `valueString` for strings | Not checked | `value` |
| Unknown code | 404, `not-found` | 404, `not-found` | Null dereference, so probably HTTP 500 (*Likely*) | 404, `not-found` |

Sources: [10.12.2 mapper][map10], [12.0.1 mapper][map], [Lite `CodeSystemService.java` L32-39][lcs]. Snowstorm 7.9.3 reports a top-level `active` instead of `inactive`. The FHIR R4 page shows HTTP 400 for an unknown code, so do not key on 404 alone: check for an `OperationOutcome` issue code of `not-found`.

**A 404 does not prove that a code is invalid.** One local fixture is a well-formed extension concept (namespace 1000124) that returns 404 on an International-only server.

### The `version` output when none is pinned

**Confirmed** as a full URI (`http://snomed.info/sct/{module}/version/{YYYYMMDD}`) on Snowstorm 8.1.2 to 12, Lite and Ontoserver. FHIR makes it optional (0..1). The resolved version was added to responses in the version 8 FHIR overhaul (release notes for 8.1.2, [CHANGELOG][cl]); output from 7.x and 8.0.0 was not traced. In the tables here, "Snowstorm 8" means 8.1.2 or later.

**Which edition answers an unpinned request varies:**

- Snowstorm uses the International code system first. If the code is not there, `$lookup` searches every published edition and reports the edition where it was found ([`FHIRCodeSystemService.java` L758-786][fcs]). One project can therefore get different `version` values for different codes.
- The Ontoserver tested answered from the Australian edition.
- FHIR allows any of this: the server "may default" to International or a locale's edition ([R4][r4sct]).

Pin the edition (`version=http://snomed.info/sct/{module}`) where the site uses a national extension.

## 3. Batching over FHIR

### `ValueSet/$expand` with an inline ValueSet

```json
{"resourceType": "Parameters", "parameter": [
  {"name": "valueSet", "resource": {"resourceType": "ValueSet", "status": "active",
    "compose": {"include": [{"system": "http://snomed.info/sct",
      "version": "http://snomed.info/sct/900000000000207008",
      "concept": [{"code": "22298006"}, {"code": "194848007"}]}]}}},
  {"name": "includeDesignations", "valueBoolean": true},
  {"name": "activeOnly", "valueBoolean": false},
  {"name": "count", "valueInteger": 200}]}
```

| | Snowstorm | Snowstorm Lite | Ontoserver |
|---|---|---|---|
| Inline value set by POST | Confirmed in source, 7.9.3 to 12 | Confirmed in source | Standard FHIR; not tested (*Likely*) |
| Allowed in read-only mode or without login | Yes, `/fhir` POST is exempt | Yes, explicitly permitted | Depends on site |
| FSN in designations | Yes | Yes | Yes (seen by GET with ECL) |
| Inactive concepts | Returned, `inactive: true` | Returned, `inactive: true` | Returned, `inactive: true` (seen) |
| Unknown codes | Silently omitted | Silently omitted | Unknown for inline lists |
| Default `count` | 1,000 | 100 | Unknown |
| Maximum per request | 10,000 ids | **250 on the first page** (see below) | Unknown |
| Version used | In `expansion.parameter` | Same | Same (seen) |

Sources: Snowstorm [`FHIRValueSetService.java` L346-386][vs], [`FHIRValueSetFinderService.java` L368-399][vf]; 10.x [L496-512][vs10]; Lite [`ValueSetService.java`][lvs] and [`ValueSetProvider.java` L320-349][lvp].

Details that matter:

- **Lite truncates silently.** For offsets below 100 the code replaces `count` with a "relevance sort window", default 250 ([L246-251][lvs], `search.valueset-expand.relevance-sort-window`). Introduced in 2.5.2. A request for 1,000 codes returns 250 with a larger `total`.
- **Use batches of 200 with an explicit `count` of at least the batch size.** That is within every known limit. Always reconcile the codes returned against the codes sent.
- **Pin the edition.** `$expand` has no search across editions. An unpinned include on Snowstorm resolves to International, so extension codes go missing although `$lookup` finds them. **Retry missing codes with `$lookup` before marking them unknown.**
- **One edition per request.** Snowstorm rejects a SNOMED expansion that spans more than one code system version.
- **Language on Snowstorm 8 to 10.** An FSN designation carries a `use` only if it has acceptability in the requested dialect ([10.12.2 `FHIRConcept.java` L136-146][fc10]). A dialect that the edition lacks can leave the FSN without its type code. From 11 the FSN always carries it.
- `expansion.contains` has no `effectiveTime`, module or attributes. It covers FSN, PT, status and version only.
- MAINT-3122 (12.0.0) fixed `activeOnly` for code systems supplied inside the request. The stored SNOMED path was not affected.

**GET alternative, seen working on Ontoserver.** `GET ValueSet/$expand?url=http://snomed.info/sct?fhir_vs=ecl/22298006 OR 233604007 OR 194848007&includeDesignations=true&activeOnly=false` returned all three concepts, including the inactive one, with FSNs. URL length limits the batch size.

### Live check of the batch request

Tried on 2026-12-15 against one Snowstorm 12.0.1 server behind a caching proxy. Replies were not kept in this repository. **Confirmed** for that server only.

| Request | Result |
|---|---|
| POST `$expand`, inline list, 200 codes and 1 code | HTTP 501 from the proxy, which accepts only GET on `$expand`. Snowstorm never saw the request, so its own support remains untested |
| GET `$expand` with an ECL list, 50 codes | Worked in 1.1 seconds, with one FSN for each code |
| The same with 100 and about 200 codes | HTTP 403 from the front-end server. URL length is the likely cause (the 50-code path was 1,427 characters and the 100-code path 2,727), but this was not confirmed |
| The same with one unknown or extension code | HTTP 400: the whole expression is rejected as invalid ECL |
| The same with an inactive code and `activeOnly=false` | The inactive code was left out without an error |
| `$lookup` by GET, active and inactive codes | Worked, usually in 0.1 to 0.25 seconds, with the FSN and full version URI |
| `$lookup` by GET, unknown and extension codes, with the International Edition named | HTTP 404 with issue code `not-found` |
| `$lookup` by POST | Worked |
| GET `$expand` with a release the server doesn't have | HTTP 404 with issue code `not-found` |

The inactive result differs from the Ontoserver GET result above, so the GET form is not portable either. The expansion reported its release in the `used-codesystem` parameter. US and GB terms were not compared.

Servers can list releases dated in the future. Which one they use when a request names only the edition was not tested.

### Bundle batch at the base URL: not portable

| | Support | Entry format |
|---|---|---|
| Snowstorm 7 to 10 | None (no provider at any tag sampled) | - |
| Snowstorm 11 and 12 | Yes ([`FHIRBundleProvider.java`][bun]) | **POST** style with a `Parameters` resource. The HTTP method is ignored, and a GET URL with a query string does not parse (*Likely*) |
| Snowstorm Lite 2.4 and later | `$lookup` only ([`FhirBatchBundleProvider.java`][lbun]) | **GET only**; anything else gets a 405 entry |
| Ontoserver 6 | `$expand`, `$lookup`, `$translate`, `$validate-code`, `$subsumes` ([docs][onto-api]) | GET or POST |

- No single entry format works on both Snowstorm and Lite.
- Snowstorm runs entries one at a time by calling its own public URL, and **does not forward the caller's `Authorization` header** (L37-38, L62-67). Behind an authenticating proxy each entry will probably fail (*Likely*). Failed entries all report status 500, so an unknown code looks like a server fault.
- No entry limit was found in Snowstorm or Lite source. Ontoserver's limit is Unknown.

### Is native mode worth having?

**Not for FSN and PT.** Native and `$expand` accept the same 10,000 ids on Snowstorm. Compared with FHIR, native:

- works only on full Snowstorm, not Lite or Ontoserver
- needs a second base URL and a branch path
- loses its POST form in read-only mode
- does not state the release in the response

It does add `effectiveTime` and `moduleId` per concept. It also has `GET /browser/{branch}/concepts?conceptIds=…&size=…`, which returns full concepts with relationships, default page 100 ([L311-335][cc]). FHIR has no portable equivalent, so reconsider native only if an attribute backfill proves too slow with one `$lookup` per code.

## 4. Finding editions and versions

**FHIR. Confirmed.** `GET CodeSystem?url=http://snomed.info/sct` returns a Bundle with one entry per edition and release, and `version` holds the full URI.

- Snowstorm lists every published version of every code system ([`FHIRCodeSystemProvider.java` L117-186][csp]).
- Lite holds one SNOMED edition at a time and returns at most one entry ([`CodeSystemProvider.java` L39-60][lcsp]).
- Ontoserver returned 254 entries in no useful order, including unpublished `xsct` ones. Add `_elements=url,version`, follow paging links, filter by module and take the highest date.

**Native. Confirmed.** `GET /codesystems` (with `latestVersion` in each item) and `GET /codesystems/{shortName}/versions`. Future-dated and internal releases are hidden by default.

**Detecting a new release.** Store the `version` URI returned with each resolved term. Compare it with the latest listed version for the same module. Comparing the version in any fresh `$lookup` also works and needs no extra endpoint.

## 5. Term facts

**Maximum length. Confirmed, and recently changed.** The limit for FSN and synonym went from 255 to **4,096 characters** with the July 2026 International Edition ([SNOMED International][len], [NLM notice][nlm]).

- NLM reports that no term in the July 2026 International release exceeded 255. The September 2026 US Edition carries only the configuration change. Longer terms may appear from the March 2027 US Edition, without further warning.
- The release file specification still shows 255 in its [example table][descfmt]. It sets an overall cap of 32 KB and leaves the limit configurable per description type ([description file spec][descfile]).
- 4,096 is a character count. UTF-8 can take more bytes than that.

**Pipe `|`. Confirmed not allowed.** "A description cannot contain a pipe character" ([Editorial Guide][punct]). The compositional grammar also excludes it from terms ([syntax][scg]). This is an authoring rule; extension content was not scanned.

**Semicolon `;`.** *Confirmed* in active synonyms: concept 114762004 has the synonym `Salmonella 1,40;z35;-`. A query for organisms with a semicolon in any description matched 13 concepts. *Unknown* for FSNs: the three matches inspected use colons in the FSN, the Editorial Guide pages read do not mention semicolons, and the server rejected a filter limited to FSNs. **Do not use `; ` as a separator that must be split again later.**

**Several active FSNs. Confirmed possible.** "There may be more than one active description with a typeId of Fully specified name", but only one should be preferred in a given language reference set ([Extension Guide][ext]). This is expected in translated editions. The rule limits preferred FSNs per reference set, not active FSNs per language.

- Choose by language, then take the first. Do not let the last one win.
- Snowstorm 8 to 10 exposes acceptability in an extension on each designation, which settles ties. **Snowstorm 11 and 12 no longer emit it.**

**SCTID format. Confirmed.**

- 6 to 18 digits ([data types][dt]), no leading zero, stored as a 64-bit integer. Handle it as a string.
- The last digit is a Verhoeff check digit ([spec][chk]).
- The second and third digits from the right are the partition: `00` is an International concept and `10` is an extension concept. `01`/`11` are descriptions and `02`/`12` are relationships ([spec][part]).

**Can a bare number be told apart from another code?** Only as strong evidence, not proof.

- A simulation over one million random numbers at each of 5 lengths (6, 7, 8, 10 and 11 digits) passed the check-digit and concept-partition tests 0.20% of the time: about 1 in 500. All 13 known concept ids tried passed.
- LOINC codes contain a hyphen and ICD-10 codes start with a letter, so neither matches a digits-only pattern. The risk is other all-digit systems (for example RxNorm ids, some NDC forms, or local ids).
- Across a whole column, a high pass rate is near-conclusive. For one value it is not.
- The tests reject typing errors offline, before any request. They do not show that the concept exists. Prefer the stored `system` value when there is one.

## 6. Licensing

This is a reading of the published text, not legal advice. Clause numbers are from the [Affiliate License Agreement on NHS TRUD][lic]. Whether that is the newest edition of the agreement was not established.

**Storing terms in records: permitted for a licensee. Confirmed.**

- Clause 2.2 allows use for internal business, the licensee's information systems and research.
- Clause 2.2.5 allows messages to third parties containing patient data, if the SNOMED content is only identifiers and descriptions.
- Clause 2.2.4 covers public systems, provided users cannot extract "any substantial portion".
- Non-Member territories need prior notice (9.3) and may incur fees (7.1). Each site is responsible for its own licence; the module should say so.

**Committing `$lookup` responses to a public MIT repository: not clearly permitted. Likely a problem.**

- Distribution is allowed inside "Licensee Products" under a sub-license (2.1.3, 2.1.5). A sub-license cannot give more rights than the licensee has, nor let the End User sub-license onward (2.5.1 to 2.5.3). MIT grants exactly those rights.
- No clause was found that exempts small excerpts or test data.
- `$lookup` responses also carry relationships and normal forms, which are the more protected part.

**Safer choices, in order:**

1. Hand-written fixtures with the real response structure but invented ids and terms.
2. Fixtures fetched at test time from a server the developer is licensed to use, and ignored by git.
3. If real content is unavoidable, a few terms with the notice from clause 8.3.1, marked as excluded from the MIT licence, after asking SNOMED International.

**Global Patient Set (GPS): worth knowing. Confirmed.** A free flat file of id, status, FSN and US English PT for all active International concepts, plus those inactivated since January 2012. No affiliate licence is needed, and storing and displaying terms is allowed everywhere ([content][gpsc], [terms][gpst]).

- The licence is **CC BY-ND 4.0** according to the implementation guide; a SNOMED brochure was reported as saying CC BY 4.0, and that was not resolved. No-derivatives makes edited excerpts doubtful.
- It has no attributes, hierarchy, translations or extension content.
- It could support an offline FSN/PT source later, without any server.

## 7. Is one `$lookup` enough?

**Yes for FSN, PT, active status and edition version. Confirmed** on current versions of all three servers, with a tolerant parser:

- Status: top-level `inactive`, else the `inactive` property. Accept real booleans and the strings `"true"`/`"false"`.
- Property values: accept any part whose name starts with `value`, and any `value[x]` type.
- A missing item means "not supplied". Leave stored data alone.

**Attributes: yes, with more work.** Request `property=normalForm`.

| Route | Snowstorm 8 to 10 | Snowstorm 11 and 12 | Lite 3 | Ontoserver 6 |
|---|---|---|---|---|
| `normalForm` string | Yes, if requested | Yes, if requested | Always, active concepts only | Yes, if requested |
| Attribute as its own property | No | Yes, flat | No | Reported by an earlier local probe; not rechecked |

- FHIR says attribute relationships "automatically become properties" ([R4][r4sct]), but support is uneven, so **`normalForm` is the only portable route**.
- Snowstorm 11 and 12's separate attribute properties drop role groups, and take their value from the destination concept id ([L231-247][map]). Concrete values such as a strength of `#500` have no destination id, so they are probably lost there (*Likely*). They are present in `normalForm`.
- Terms inside `normalForm` differ: Snowstorm wrote FSNs in the local fixtures, while Ontoserver wrote PTs. Store ids and treat the inline terms as display only.
- Ontoserver may prefix the expression with `===` and nest refinements in brackets.
- Inactive concepts have no useful definition. In the local Snowstorm fixture the `normalForm` property is present but has no value; Lite never sends it for them. Ontoserver was not asked for it on an inactive concept. An inactive result is not evidence that an attribute was removed.
- `$expand` does not return attributes, so an attribute backfill costs one `$lookup` per code.

A FHIR-only design can therefore serve a later attributes release without changing the first release's storage, provided it stores the concept id and the edition version with each term.

## Not determined

- How commonly secured sites expose the native Snowstorm API.
- Ontoserver limits for `$expand` and batch bundles, and its handling of unknown codes in an inline list.
- Whether any FSN contains a semicolon.
- Whether servers without such a proxy handle 200-code expansions well, and how fast.
- Which release a server uses for an edition that has future-dated releases.
- The actual HTTP status Lite returns for an unknown code.
- Whether SNOMED International would accept small excerpts as public test fixtures.

**Before adding batching in a later release:** run the inline `$expand` request above, with an inactive code, an unknown code and an extension code, against each server type to be supported.

[mini]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/core/data/domain/ConceptMini.java
[cl]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/CHANGELOG.md
[cc]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/rest/ConceptController.java#L104-L335
[ch]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/rest/ControllerHelper.java#L290-L298
[cs]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/core/data/services/ConceptService.java#L381-L384
[sec]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/config/SecurityAndUriConfig.java#L160-L204
[nginx]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/docs/nginx-setup.md
[secdoc]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/docs/security-configuration.md
[fh]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/FHIRHelper.java#L304-L336
[desc]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/core/data/domain/Description.java#L511-L518
[map]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/HapiParametersMapper.java#L187-L248
[map10]: https://github.com/IHTSDO/snowstorm/blob/10.12.2/src/main/java/org/snomed/snowstorm/fhir/services/HapiParametersMapper.java#L80-L210
[fcs]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/FHIRCodeSystemService.java#L758-L786
[csp]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/FHIRCodeSystemProvider.java#L117-L186
[vs]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/FHIRValueSetService.java#L346-L386
[vf]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/FHIRValueSetFinderService.java#L368-L399
[vs10]: https://github.com/IHTSDO/snowstorm/blob/10.12.2/src/main/java/org/snomed/snowstorm/fhir/services/FHIRValueSetService.java#L496-L512
[fc10]: https://github.com/IHTSDO/snowstorm/blob/10.12.2/src/main/java/org/snomed/snowstorm/fhir/domain/FHIRConcept.java#L119-L148
[bun]: https://github.com/IHTSDO/snowstorm/blob/12.0.1/src/main/java/org/snomed/snowstorm/fhir/services/FHIRBundleProvider.java#L33-L89
[lc]: https://github.com/IHTSDO/snowstorm-lite/blob/3.0.0/src/main/java/org/snomed/snowstormlite/domain/FHIRConcept.java#L75-L177
[lcs]: https://github.com/IHTSDO/snowstorm-lite/blob/3.0.0/src/main/java/org/snomed/snowstormlite/service/CodeSystemService.java#L32-L39
[lcsp]: https://github.com/IHTSDO/snowstorm-lite/blob/3.0.0/src/main/java/org/snomed/snowstormlite/fhir/CodeSystemProvider.java#L39-L60
[lvs]: https://github.com/IHTSDO/snowstorm-lite/blob/3.0.0/src/main/java/org/snomed/snowstormlite/service/ValueSetService.java#L239-L376
[lvp]: https://github.com/IHTSDO/snowstorm-lite/blob/3.0.0/src/main/java/org/snomed/snowstormlite/fhir/ValueSetProvider.java#L115-L349
[lbun]: https://github.com/IHTSDO/snowstorm-lite/blob/3.0.0/src/main/java/org/snomed/snowstormlite/fhir/FhirBatchBundleProvider.java#L46-L145
[onto-cs]: https://ontoserver.csiro.au/docs/6.32.3/api-fhir-codesystem.html
[onto-api]: https://ontoserver.csiro.au/docs/6.32.3/api-fhir.html
[lookup]: https://hl7.org/fhir/R4/codesystem-operation-lookup.html
[r4sct]: https://hl7.org/fhir/R4/snomedct.html
[tho]: https://terminology.hl7.org/SNOMEDCT.html
[len]: https://www.snomed.org/news/blog:-snomed-international-concludes-community-feedback-period-on-proposed-description-character-limit-increase-and-finalizes-next-steps
[nlm]: https://www.nlm.nih.gov/pubs/techbull/so26/brief/so26_snomed_us.html
[descfmt]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-release-file-specification/reference-set-release-file-specification/5.2-reference-set-types/5.2.4-metadata-reference-sets/5.2.4.3-description-format-reference-set
[descfile]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-release-file-specification/component-release-file-specification/4.2-file-format-specifications/4.2.2-description-file-specification
[punct]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-editorial-guide/readme/authoring/general-naming-conventions/punctuation-and-symbols
[scg]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-compositional-grammar-specification/design/5-syntax-specification
[ext]: https://docs.snomed.org/snomed-ct-practical-guides/snomed-ct-extension-guide/5-key-steps/5.4-authoring/5.4.3-authoring-descriptions/5.4.3.1-add-description-in-an-extension
[dt]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-release-file-specification/release-types-packages-and-files/3.1-common-features-of-all-release-files/3.1.2-release-file-data-types
[chk]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-release-file-specification/snomed-ct-identifiers/6.4-check-digit
[part]: https://docs.snomed.org/snomed-ct-specifications/snomed-ct-release-file-specification/snomed-ct-identifiers/6.5-partition-identifier
[lic]: https://isd.digital.nhs.uk/trud/users/guest/filters/0/licence/4
[gpsc]: https://docs.snomed.org/implementation-guides/gps-implementation-guide/global-patient-set-content
[gpst]: https://docs.snomed.org/implementation-guides/gps-implementation-guide/technical-application
