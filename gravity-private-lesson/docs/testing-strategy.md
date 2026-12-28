# Private-Lesson Registration Testing Strategy

This document describes the testing strategy for the
`gravity-private-lesson` plugin **after its rewrite for the
private-lesson schema** (household-level lesson selects, per-student
pages 1–5, lesson-catalog admin instead of pricing arrays, dev-tools
admin, guardian-waiver fan-out, etc.). It supersedes the
group-lesson-era strategy.

## Test Layers

| Layer | Name              | Scope                                                                     | Tools                              |
|-------|-------------------|---------------------------------------------------------------------------|------------------------------------|
| 0     | **PHP Compatibility** | Source compiles cleanly under PHP 7.4                                  | PHP_CodeSniffer (PHPCompatibility) |
| 1     | **Unit**          | Pure logic with WordPress / Gravity Forms mocked via Brain\Monkey         | PHPUnit 9 + Brain\Monkey + Mockery |
| 3     | **Integration**   | Real WordPress runtime + real database; full plugin bootstrap             | PHPUnit 9 + wp-test-lib            |
| 5     | **E2E**           | Browser-driven against a live test site (default) or local wp-env         | Playwright + wp-env                |

Layers 2 and 4 are intentionally unused (kept open for future
contract / API tests).

---

## Critical Regression Scenarios

Each scenario is tracked across the layers it can realistically be
covered at. Scenarios marked ❌ everywhere are listed under
[Current Gaps](#current-gaps).

### Form Submission / Data Integrity

| #  | Scenario                              | Description                                                                                                                                | Unit | Integ | E2E |
|----|---------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------|:----:|:-----:|:---:|
| 1  | Membership authorization              | Anonymous users cannot submit; logged-in users pass                                                                                        |  ✅  |   ❌   |  ❌  |
| 2  | num_students range                    | `num_students` must be ≥1 and ≤ `max_group_size`; boundary, zero, exceeded                                                                 |  ✅  |   ❌   |  ❌  |
| 3  | num_students bypass when max=0        | Validation skipped when `max_group_size` is 0 (no cap configured)                                                                          |  ✅  |   ❌   |  ❌  |
| 4  | Student name validation               | Both first and last name are required                                                                                                      |  ✅  |   ❌   |  ❌  |
| 5  | Youth age + birth-date validation     | Youth age requires a parsable `MM/DD/YYYY`; invalid month / format / missing values blocked                                                |  ✅  |   ❌   |  ❌  |
| 6  | Adults skip youth requirements        | Adult age range bypasses youth-only birth-date check                                                                                       |  ✅  |   ❌   |  ❌  |
| 7  | Household lesson required             | At least one of `priv_ski`, `priv_sb`, `multi_ski`, `multi_sb` must be selected                                                            |  ✅  |   ❌   |  ❌  |
| 8  | Lesson capacity check                 | `validate_lesson_capacity()` blocks registration when the picked household lesson is at its catalog limit                                  |  ✅  |   ❌   |  ❌  |
| 9  | GF hook chain registration            | All `gform_*_<form_id>` hooks register on plugin boot                                                                                      |  ❌  |  ✅   |  ❌  |
| 10 | Confirmation token replacement        | `gform_confirmation` replaces `{confirmation_number}` and short-name tokens with entry data                                                |  ❌  |  ✅   |  ❌  |
| 11 | Entry update journaling               | `handle_post_update` writes a labeled diff to the journal table                                                                            |  ❌  |  ✅   |  ❌  |

### Guardian-waiver Notification (new)

| #  | Scenario                                  | Description                                                                                          | Unit | Integ | E2E |
|----|-------------------------------------------|------------------------------------------------------------------------------------------------------|:----:|:-----:|:---:|
| 12 | Filled-only inclusion                     | Only non-empty `guardian_email[_2..5]` fields contribute to the recipient list                       |  ✅  |   ❌   |  ❌  |
| 13 | Skip when guardian == contact             | Guardian addresses matching the contact email (case-insensitive) are dropped                         |  ✅  |   ❌   |  ❌  |
| 14 | Case-insensitive dedupe                   | Multiple guardians supplying the same address (any case) appear once in BCC                          |  ✅  |   ❌   |  ❌  |
| 15 | num_students gate                         | `guardian_email_3..5` ignored when `num_students < 3`                                                |  ✅  |   ❌   |  ❌  |
| 16 | Empty list disables notification          | If filtering removes everyone, `gform_disable_notification_<form_id>` returns true (0 emails sent)   |  ✅  |   ❌   |  ❌  |
| 17 | Invalid emails dropped                    | `is_email()` failures are filtered out                                                                |  ✅  |   ❌   |  ❌  |
| 18 | Privacy via From-as-To                    | `to` is set to the notification's `from` address; all guardians sit in `bcc` so they stay private    |  ✅  |   ❌   |  ❌  |
| 19 | Routing wiped                             | Pre-configured `routing` is cleared so it cannot override our To/Bcc                                 |  ✅  |   ❌   |  ❌  |
| 20 | Other notifications untouched             | Notifications whose name does not match are passed through unchanged                                  |  ✅  |   ❌   |  ❌  |

### Field Metadata

| #  | Scenario                              | Description                                                                                          | Unit | Integ | E2E |
|----|---------------------------------------|------------------------------------------------------------------------------------------------------|:----:|:-----:|:---:|
| 21 | Lookup by short name                  | `by_short_name`, `fid`, `has` resolve the right `FieldMeta` entries                                   |  ✅  |   ❌   |  ❌  |
| 22 | Lookup by field ID                    | `by_field_id`, `sn`, `has_fid` resolve correctly                                                      |  ✅  |   ❌   |  ❌  |
| 23 | Filtering by type / page / section    | `by_type`, `by_page`, `by_section` return the right subsets and `[]` for unknowns                    |  ✅  |   ❌   |  ❌  |

### Admin / Lifecycle

| #  | Scenario                                  | Description                                                                                                              | Unit | Integ | E2E |
|----|-------------------------------------------|--------------------------------------------------------------------------------------------------------------------------|:----:|:-----:|:---:|
| 24 | Plugin recognised by WordPress            | Plugin header detected on the plugins page                                                                               |  ❌  |   ❌   |  ✅  |
| 25 | Lesson Management top-level menu          | `private-lesson-management` admin page renders with tabbed cards                                                         |  ❌  |   ❌   |  ✅  |
| 26 | Registration entry list                   | `RegistrationManagementAdmin` (extends `EntryManagementAdmin`) lists private-lesson entries                              |  ✅  |   ❌   |  ❌  |
| 27 | Lesson catalog read-only display          | Catalog table renders with all configured lessons + limits                                                                |  ❌  |   ❌   |  ✅  |
| 28 | Lesson limits POST round-trip             | Saving a limit value persists across reload                                                                              |  ❌  |   ❌   |  ✅  |
| 29 | Catalog JSON export                       | Download produces a valid JSON file with the catalog payload                                                              |  ❌  |   ❌   |  ✅  |
| 30 | Catalog JSON import + revert              | Upload backs up current catalog; revert restores it (tested via shared `DownloadableCardSetting` plumbing)                |  ❌  |  ✅   |  ❌  |
| 31 | Dev Tools page (gated by dev_mode)        | Page only registers when `config['dev_mode'] === true`; reset action journals to `devtools.reset_options`                |  ✅  |   ❌   |  ❌  |
| 32 | Admin nonce protection                    | All card-setting POST actions require a valid nonce; missing/invalid/wrong-action nonces are rejected                    |  ❌  |  ✅   |  ❌  |
| 33 | Capability gating                         | Only administrators can perform card-setting POST actions                                                                |  ❌  |  ✅   |  ❌  |
| 34 | View Entry Detail extension               | `extend_entry()` injects `transaction_id` and joined entry notes into the rendered detail view                            |  ✅  |   ❌   |  ❌  |

### Database / Journal

| #  | Scenario                                  | Description                                                                                          | Unit | Integ | E2E |
|----|-------------------------------------------|------------------------------------------------------------------------------------------------------|:----:|:-----:|:---:|
| 35 | Journal table creation                    | `check_and_create_tables()` creates `lr_journal` with the expected schema                            |  ❌  |  ✅   |  ❌  |
| 36 | Journal insert (string extra)             | `log_into_journal()` persists scope, action, target_id, requester_id, and string extra              |  ❌  |  ✅   |  ❌  |
| 37 | Journal insert (array extra)              | Array / object extra is JSON-encoded before INSERT                                                   |  ❌  |  ✅   |  ❌  |
| 38 | Journal date-range query                  | `get_general_journal()` honours the date range bounds                                                |  ❌  |  ✅   |  ❌  |
| 39 | Post-submission journaling                | `handle_post_submission()` writes a `lesson_registration.submit` row with member name               |  ✅  |   ❌   |  ❌  |
| 40 | Post-update journaling                    | `handle_post_update()` writes a `lesson_registration.update` row with diff payload                  |  ✅  |  ✅   |  ❌  |
| 41 | Entry deletion journaling                 | `handle_entry_deletion()` writes a `lesson_registration.delete` row even if the entry is gone        |  ✅  |   ❌   |  ❌  |
| 42 | Journal no-op without DB                  | All three handlers return without crashing when the database manager is unavailable                  |  ✅  |   ❌   |  ❌  |

### Reports

| #  | Scenario                                  | Description                                                                                          | Unit | Integ | E2E |
|----|-------------------------------------------|------------------------------------------------------------------------------------------------------|:----:|:-----:|:---:|
| 43 | Report page renders                       | `private-lesson-report` page shows time-slot filter and all 7 report buttons                         |  ❌  |   ❌   |  ✅  |
| 44 | Each report renders content               | Summary, Detail, Class, Ability, Age, Waitlist, Action Log all render a container with content      |  ❌  |   ❌   |  ✅  |
| 45 | CSV export button                         | The 💾 export control is present and clickable after a report renders                                |  ❌  |   ❌   |  ✅  |
| 46 | Household lesson extraction               | `extract_household_lesson()` returns the populated select (priv_ski / priv_sb / multi_ski / multi_sb), strips `\|` payload, and falls back to `[]` empty when none |  ✅  |   ❌   |  ❌  |
| 47 | Entry lifecycle in reports                | Submit → appears in Detail → edit reflected → trash → removed                                        |  ❌  |   ❌   |  ✅  |
| 48 | Summary tally aggregates                  | `LessonSummaryReport` accumulates household + student counts per `(select, label)` and sorts deterministically                                       |  ✅  |   ❌   |  ❌  |
| 49 | Detail one-row-per-student                | `LessonDetailReport` emits one row per filled student with member/lesson/profile fields and sorts by (label, member, student_index)                  |  ✅  |   ❌   |  ❌  |
| 50 | Class report excludes waitlist            | `ClassReport` drops entries whose lesson label contains "waitlist" and keeps normal lessons                                                          |  ✅  |   ❌   |  ❌  |
| 51 | Ability summary tally + unspecified       | `AbilitySummaryReport` tallies per `(label, ability_level)`, substitutes `(unspecified)` for blanks, and excludes waitlist                           |  ✅  |   ❌   |  ❌  |
| 52 | Age summary tally + folding               | `AgeSummaryReport` tallies per `(label, age_bucket)`, folds "17 years or younger" with `student_age`, and excludes waitlist                          |  ✅  |   ❌   |  ❌  |
| 53 | Waitlist report inverse of class          | `WaitListReport` keeps only entries whose lesson label contains "waitlist" and drops normal lessons                                                  |  ✅  |   ❌   |  ❌  |

### Summary

|             | Total | Covered (≥ 1 layer) | Gaps |
|-------------|:-----:|:-------------------:|:----:|
| Scenarios   | 53    | 53                  |  0   |

---

## Layer 0 — PHP 8.3 Compatibility

```bash
cd gravity-private-lesson
composer test:compat
```

Runs PHP_CodeSniffer with the `PHPCompatibility` standard against
`include/`, `lib/`, and `script/`, targeting `testVersion 8.3`. The
deployment runs it too, so deploys fail fast on incompatible code.

---

## Layer 1 — Unit Tests

### How to run

```bash
cd gravity-private-lesson
composer test                # all unit tests
composer test:coverage       # add Xdebug for line-coverage report
```

### Inventory (109 tests)

| File                              | Tests | Area                                                                                                   |
|-----------------------------------|:-----:|--------------------------------------------------------------------------------------------------------|
| `FieldMetaCollectionTest`         | 17    | Field-metadata lookup: short-name, field-id, type, page, section; `has` / `has_fid`; empty collection  |
| `GravityLessonValidationTest`     | 26    | Membership auth, num_students range, student-name pair, youth age + birth-date, adult passthrough, household-lesson-required (#7), lesson-capacity (#8) |
| `GuardianNotificationTest`        | 13    | Waiver-notification fan-out: filled-only, contact-skip, dedupe, num_students gate, disable-on-empty, routing wipe, From-as-To, name-mismatch passthrough, disable-filter |
| `LessonJournalingTest`            | 12    | Post-submission / post-update / entry-deletion journaling; null-DB safety; member-name fallback        |
| `LessonReportBaseTest`            |  7    | `extract_household_lesson` (priv_ski / multi_sb / pipe-stripping / empty), `is_waitlist_label`, `extract_member_name`, `iterate_students` skip-blank |
| `ReportsTest`                     | 13    | One regression test per concrete report: Summary tally, Detail per-student + sort, Class/Ability/Age waitlist exclusion, Ability `(unspecified)`, Age folding, Waitlist inverse |
| `RegistrationAdminTest`           | 11    | Entry-list column rendering: lesson (resolved + pipe-stripped), discipline, date_created, priv_ski pipe strip; `extend_entry()` note injection (#26, #34) |
| `DevToolsTest`                    | 10    | Dev-mode gating (#31), `reset_all_options` deletes form_id + catalog options, journals `devtools.reset_options`, clears cache, rejects non-admin |

All unit tests run with WordPress + Gravity Forms functions stubbed
through `Brain\Monkey`; private methods are exercised via reflection.

---

## Layer 3 — Integration Tests

### How to run

```bash
# One-time setup (creates the shared WP test database)
bash script/setup-wp-tests.sh

cd gravity-private-lesson
composer test:wp
```

### Inventory (27 tests)

| File                                | Tests | Area                                                                                                  |
|-------------------------------------|:-----:|-------------------------------------------------------------------------------------------------------|
| `AdminNonceIntegrationTest`         | 8     | `{slug}_nonce` / `{slug}_action` derivation; missing / invalid / wrong-action / valid token paths; capability gating (admin / subscriber / anonymous) |
| `DatabaseManagerIntegrationTest`    | 7     | `check_and_create_tables`, `log_into_journal` (string + array extra), `get_general_journal` date-range filtering |
| `EntryUpdateIntegrationTest`        | 2     | `handle_post_update` writes a labeled diff; identical old/new entry produces no journal row          |
| `GravityFormsHooksIntegrationTest`  | 3     | Form-id-scoped GF filters/actions register on boot; `gform_confirmation` token replacement            |
| `CatalogImportRevertTest`           | 7     | `LessonCatalog` export → import → revert round-trip; backup lifecycle; persistence after import; empty-payload rejection (#30) |

---

## Layer 5 — E2E Tests

Browser tests against a complete WordPress site with Gravity Forms are kept
outside this repository, because they depend on that site.

---

## Current Gaps

All 53 scenarios now have automated coverage at ≥ 1 layer. 🎉

**Lower priority items worth tracking:**

- **Build pipeline regressions** — the `private-lesson-autogen.json`
  must keep populating the four lesson `select` choices via the
  `gform_pre_render` hook in `GravityPrivateLessonRegistration`. A
  smoke test that loads the form and asserts the dropdowns are
  non-empty would catch a regression here.
- **Reports against an empty database** — currently the five
  household-lesson reports return `[]` quietly when no entries match.
  Worth an integration test that loads a known fixture entry and
  asserts each report has ≥1 row. (The unit suite covers the
  per-entry transformations, but not the GFAPI fetch path.)

---

## Conventions

- **Run all unit + integration tests before deploy.**
  `composer test && composer test:wp` from the plugin root. The
  deployment runs Layer 0 itself.
- **One unit test file per behaviour cluster**, mirrored in the
  scenario table above. New scenarios get a row + an `❌`/`✅`
  before the implementing PR is merged.
- **Reflection over visibility hacks.** Private methods are tested
  via `\ReflectionMethod`; do not relax visibility for the sake of a
  test.
- **No live network in unit tests.** WP / GF symbols are stubbed via
  `Brain\Monkey`; database access is reserved for Layer 3.
- **E2E tests use unique tags** (e.g. random student names) so they
  are idempotent against shared test sites.
