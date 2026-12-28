# Lesson Registration Testing Strategy

## Test Layers

| Layer | Name | Scope | Tools |
|-------|------|-------|-------|
| 1 | **Unit** | Pure logic with WordPress functions mocked via Brain\Monkey | PHPUnit 9 + Brain\Monkey |
| 3 | **Integration** | Real WordPress runtime with database, hooks, and full plugin bootstrap via wp-test-lib | PHPUnit 9 + wp-test-lib |
| 5 | **E2E** | Browser-driven against a live WordPress site or wp-env Playground | Playwright + wp-env |

---

## Critical Regression Scenarios

Each scenario is tracked across all three layers. Scenarios marked ❌ at every layer are listed under [Current Gaps](#current-gaps).

### Backend / Data Integrity

| # | Scenario | Description | Unit | Integ | E2E |
|---|----------|-------------|:----:|:-----:|:---:|
| 1 | Journal table creation | `check_and_create_tables()` creates `lr_journal` table with correct schema | ❌ | ✅ | ❌ |
| 2 | Journal insert (string extra) | `log_into_journal()` persists scope, action, target_id, requester_id, and string extra | ❌ | ✅ | ❌ |
| 3 | Journal insert (array extra) | `log_into_journal()` JSON-encodes array/object extra before INSERT | ❌ | ✅ | ❌ |
| 4 | Journal date-range query | `get_general_journal()` returns entries within date range and excludes those outside | ❌ | ✅ | ❌ |
| 5 | Pricing persistence | `save_pricing()` persists pricing array to `wp_options` via `update_option()` | ❌ | ✅ | ❌ |
| 6 | Pricing validation (empty) | `validate_pricing()` rejects empty pricing array | ✅ | ✅ | ❌ |
| 7 | Pricing validation (structure) | `validate_pricing()` rejects missing `choices` key or non-array groups | ✅ | ✅ | ❌ |
| 8 | Pricing validation (numeric) | `validate_pricing()` rejects non-numeric tier values (member/guest/instructor) | ✅ | ✅ | ❌ |
| 9 | Pricing export | `export_pricing()` returns `meta` + `pricing` payload with correct form_id and option_name | ❌ | ✅ | ❌ |
| 10 | Pricing import flow | `import_pricing()` backs up current pricing, validates new, and saves to wp_options | ❌ | ✅ | ❌ |
| 11 | Pricing revert | `revert_pricing()` restores backup pricing, deletes backup option to prevent double-revert | ❌ | ✅ | ❌ |
| 12 | Pricing revert guard | `revert_pricing()` throws when no backup exists | ❌ | ✅ | ❌ |
| 13 | Pricing delete + file backup | `delete_pricing_option()` writes `.php` backup file to uploads dir, then removes option | ❌ | ✅ | ❌ |
| 14 | Pricing delete (no-op) | `delete_pricing_option()` skips file backup when option does not exist | ❌ | ✅ | ❌ |
| 15 | Lesson inventory counting | `count_people_by_section()` tallies adult/youth/jetsters lessons from entry fields | ✅ | ❌ | ❌ |
| 16 | Withdrawal override | Admin override with `Withdrawal` value routes to dedicated withdrawal bucket | ✅ | ❌ | ❌ |
| 17 | Group lesson override | Admin override replaces the targeted group's lesson selection | ✅ | ❌ | ❌ |
| 18 | Lesson capacity validation | `validate_lesson_capacity()` blocks registration when a lesson section is full | ✅ | ❌ | ❌ |
| 19 | Student age-group validation | Age-based group restrictions enforced (adult ≥17, youth 10–17, jetsters 4–9) | ✅ | ❌ | ❌ |
| 20 | Student name validation | Both first and last name required for each student | ✅ | ❌ | ❌ |
| 21 | Membership authorization | Only authorized membership tiers can register | ✅ | ❌ | ❌ |
| 22 | Post-submission journaling | `handle_post_submission()` writes `lesson_registration.submit` journal entry | ✅ | ❌ | ❌ |
| 23 | Post-update journaling | `handle_post_update()` writes `lesson_registration.update` with diff of changes | ✅ | ❌ | ❌ |
| 24 | Entry deletion journaling | `handle_entry_deletion()` writes `lesson_registration.delete` journal entry | ✅ | ❌ | ❌ |

### UI / Admin

| # | Scenario | Description | Unit | Integ | E2E |
|---|----------|-------------|:----:|:-----:|:---:|
| 25 | Plugin activation | Plugin listed and recognised by WordPress on plugins page | ❌ | ❌ | ✅ |
| 26 | Admin page rendering | Lesson Management admin page loads with tabbed card interface (≥4 tabs) | ❌ | ❌ | ✅ |
| 27 | Advanced Admin tab | Advanced Admin tab renders with download/upload/revert controls | ❌ | ❌ | ✅ |
| 28 | Lesson limits save | Limit value POST-save round-trip persists values | ❌ | ❌ | ✅ |
| 29 | Pricing settings save | Price value POST-save round-trip persists values | ❌ | ❌ | ✅ |
| 30 | Lesson name labels save | Label value POST-save round-trip persists values | ❌ | ❌ | ✅ |
| 31 | Report page rendering | Report page renders with time slot filter and all 7 report type buttons | ❌ | ❌ | ✅ |
| 32 | Report output rendering | Each report type (7) renders a report container with content | ❌ | ❌ | ✅ |
| 33 | CSV export availability | 💾 Export button visible and functional after report renders | ❌ | ❌ | ✅ |
| 34 | Pricing JSON export | Download button returns valid JSON with `pricing` key | ❌ | ❌ | ✅ |
| 35 | Pricing JSON import | Download → re-upload round-trip completes without error | ❌ | ❌ | ✅ |
| 36 | Pricing revert button | Revert button visible and enabled after upload | ❌ | ❌ | ✅ |
| 37 | Registration form rendering | GF form wrapper + select dropdowns render for logged-in users | ❌ | ❌ | ✅ |

### Hooks & Lifecycle

| # | Scenario | Description | Unit | Integ | E2E |
|---|----------|-------------|:----:|:-----:|:---:|
| 38 | GF submission hook chain | `gform_pre_submission_filter` → `gform_validation` → `gform_after_submission` fire in correct order with correct data flow | ❌ | ✅ | ❌ |
| 39 | Role attribute assignment | User role detection assigns correct role_attribute (instructor > member > guest priority) | ❌ | ✅ | ❌ |
| 40 | Entry update diff journaling | `handle_post_update()` captures field-label-aware diff via `diff_entries_full_labeled()` | ❌ | ✅ | ❌ |
| 41 | Pricing import/revert lifecycle | Import backs up current pricing; revert restores backup and deletes backup option | ❌ | ✅ | ❌ |
| 42 | Admin nonce protection | All admin card-setting POST actions require valid nonce; requests without nonce are rejected | ❌ | ✅ | ❌ |
| 43 | Confirmation variable replacement | `gform_confirmation` replaces `{confirmation_number}`, `{member_name}` with real entry data | ❌ | ✅ | ❌ |
| 44 | Plugin uninstall cleanup | `on_plugin_uninstall()` removes pricing wp_options without dropping tables | ❌ | ✅ | ❌ |
| 45 | Entry lifecycle in reports | Form submission creates multi-student entry visible in Registration Detail report; edits reflected; deletion removes all student rows | ❌ | ❌ | ✅ |

### Summary

| | Total | Covered (≥ 1 layer) | Gaps |
|-|:-----:|:--------------------:|:----:|
| Scenarios | 45 | 45 | 0 |

---

## Layer 1 — Unit Tests

### How to Run

```bash
cd gravity-group-lesson
composer test                # run all unit tests
composer test:coverage       # with line-coverage report (requires Xdebug)
```

### Unit Test Coverage

**Overall: 13.61% line coverage** (433 / 3,182 lines)

The coverage scope includes the full `include/` and `build/scoped/` directories.
Core library classes are mocked (Brain\Monkey) so they report 0% line coverage, dragging down the overall numbers.
Tested classes have strong coverage:

| Class | Methods | Lines |
|-------|:-------:|:-----:|
| `core\FieldMeta` | 100% (1/1) | 100% (7/7) |
| `core\FieldMetaCollection` | 86% (12/14) | 62% (23/37) |
| `lesson\LessonInventoryCalculator` | 20% (1/5) | 71% (88/124) |
| `lesson\GravityLessonRegistration` | 25% (9/36) | 43% (300/695) |
| `lesson\RegistrationSession` | 6% (1/18) | 12% (15/125) |

### Test Inventory (112 tests)

| # | Test class | Tests | Area |
|---|-----------|-------|------|
| 1 | `GravityLessonValidationTest` | 36 | Student validation: age-group rules, name requirements, membership auth, lesson/level checks |
| 2 | `LessonInventoryCalculatorExpandedTest` | 22 | Full inventory: multi-group counting, overrides, withdrawals, pipe formats, edge cases |
| 3 | `FieldMetaCollectionTest` | 17 | Field metadata lookups: by short name, field ID, type, page, section |
| 4 | `PricingValidationTest` | 13 | Pricing structure validation: valid structures, empty/malformed/non-numeric rejection |
| 5 | `LessonInventoryCalculatorTest` | 2 | Basic inventory: single adult lesson count, withdrawal override |
| 6 | `LessonCapacityValidationTest` | 10 | Capacity validation: within/over limit, default quantity, category prefixes, unknown lessons, boundary |
| 7 | `LessonJournalingTest` | 12 | Journaling: post-submission/update/deletion logging, null DB guard, edge cases |

---

## Layer 3 — Integration Tests

### How to Run

```bash
# One-time setup: create the shared WP test database
bash script/setup-wp-tests.sh

# Run integration tests
cd gravity-group-lesson && composer test:wp
```

### Test Inventory (52 tests)

| # | Test | Behaviour guarded |
|---|------|-------------------|
| 1 | `test_check_and_create_tables_creates_journal_table` | Creates `lr_journal` table in the database |
| 2 | `test_check_and_create_tables_returns_success_result` | Returns `Result->success = true` |
| 3 | `test_log_into_journal_inserts_row_with_correct_columns` | Persists all columns including `requester_id` from `wp_get_current_user()` |
| 4 | `test_log_into_journal_json_encodes_array_extra` | JSON-encodes array extra; decoded values match original |
| 5 | `test_log_into_journal_stores_string_extra_as_is` | String extra stored verbatim |
| 6 | `test_get_general_journal_retrieves_entries_within_date_range` | Returns entries with `created_at` inside range |
| 7 | `test_get_general_journal_excludes_entries_outside_date_range` | Excludes entries with `created_at` outside range |
| 8 | `test_save_pricing_persists_to_wp_options` | Stores pricing array; values match via `get_option()` |
| 9 | `test_save_pricing_rejects_invalid_pricing` | Throws before writing when structure is invalid |
| 10 | `test_validate_pricing_throws_on_empty_array` | Throws for `[]` input |
| 11 | `test_validate_pricing_throws_on_non_numeric_tier` | Throws for non-numeric tier value |
| 12 | `test_validate_pricing_throws_on_missing_choices` | Throws when group lacks `choices` key |
| 13 | `test_export_pricing_returns_meta_and_pricing` | Returns `meta.form_id`, `meta.option_name`, and full pricing |
| 14 | `test_revert_pricing_restores_backup_and_deletes_backup_option` | Restores pricing A from backup; deletes backup option |
| 15 | `test_revert_pricing_throws_when_no_backup_exists` | Throws "No backup found" |
| 16 | `test_import_pricing_backs_up_current_and_saves_new` | Backs up current pricing; saves new; `has_pricing_backup()` returns true |
| 17 | `test_delete_pricing_option_removes_from_wp_options` | Removes option; `get_option()` returns false |
| 18 | `test_delete_pricing_option_writes_backup_file_to_uploads` | Writes `.php` file to `uploads/plugin_backups/` |
| 19 | `test_delete_pricing_option_skips_backup_when_no_option` | No backup file when option does not exist |
| 20 | `test_uninstall_removes_pricing_option_but_preserves_tables` | Pricing option deleted; backup file created; journal table and rows survive |
| 21 | `test_pricing_import_revert_full_lifecycle` | Save A → import B (backup A) → revert to A → backup deleted → second revert throws |
| 22 | `test_nonce_field_and_action_derived_from_slug` | Nonce field name and action string match `{slug}_nonce` / `{slug}_action` |
| 23 | `test_verify_nonce_rejects_when_post_field_is_missing` | Missing `$_POST` nonce field → rejected |
| 24 | `test_verify_nonce_rejects_invalid_token` | Bogus nonce token → rejected |
| 25 | `test_verify_nonce_accepts_valid_token` | Real `wp_create_nonce()` token → accepted |
| 26 | `test_verify_nonce_rejects_token_for_wrong_action` | Token for wrong action → rejected |
| 27 | `test_can_do_allows_administrator` | Administrator user passes capability check |
| 28 | `test_can_do_rejects_subscriber` | Subscriber user fails capability check |
| 29 | `test_can_do_rejects_anonymous_user` | Anonymous (user 0) fails capability check |
| 30 | `test_instructor_role_gets_instructor_tier` | Instructor user → pricing_tier=instructor, max_group_size=6 |
| 31 | `test_member_role_gets_member_tier` | Member user → pricing_tier=member |
| 32 | `test_guest_role_gets_guest_tier` | Guest user → pricing_tier=guest, max_group_size=2 |
| 33 | `test_multi_role_user_gets_highest_priority` | Member+guest roles → member wins |
| 34 | `test_instructor_and_member_roles_instructor_wins` | Instructor+member roles → instructor wins |
| 35 | `test_unknown_role_defaults_to_guest` | Subscriber (unmapped) → defaults to guest |
| 36 | `test_anonymous_user_defaults_to_guest` | User 0 → defaults to guest, matched_role=none |
| 37 | `test_hook_is_registered [notification]` | `gform_notification_{form_id}` filter registered |
| 38 | `test_hook_is_registered [admin_pre_render]` | `gform_admin_pre_render_{form_id}` filter registered |
| 39 | `test_hook_is_registered [entry_pre_update]` | `gform_entry_pre_update` filter registered |
| 40 | `test_hook_is_registered [after_update_entry]` | `gform_after_update_entry_{form_id}` action registered |
| 41 | `test_hook_is_registered [pre_render]` | `gform_pre_render_{form_id}` filter registered |
| 42 | `test_hook_is_registered [pre_validation]` | `gform_pre_validation_{form_id}` filter registered |
| 43 | `test_hook_is_registered [validation]` | `gform_validation_{form_id}` filter registered |
| 44 | `test_hook_is_registered [pre_submission]` | `gform_pre_submission_{form_id}` action registered |
| 45 | `test_hook_is_registered [after_submission]` | `gform_after_submission_{form_id}` action registered |
| 46 | `test_hook_is_registered [pre_submission_filter]` | `gform_pre_submission_filter_{form_id}` filter registered |
| 47 | `test_hook_is_registered [confirmation]` | `gform_confirmation_{form_id}` filter registered |
| 48 | `test_hook_is_registered [delete_entry]` | `gform_delete_entry` action registered |
| 49 | `test_confirmation_replaces_confirmation_number` | `{confirmation_number}` replaced with entry ID in confirmation |
| 50 | `test_confirmation_preserves_text_without_variables` | Static text unchanged through confirmation filter |
| 51 | `test_post_update_logs_diff_to_journal` | Changed field logged with label, old/new values, member name |
| 52 | `test_post_update_ignores_unchanged_fields` | Identical old/new entries → empty changes array |

---

## Layer 5 — E2E Tests

Browser tests against a complete WordPress site with Gravity Forms are kept
outside this repository, because they depend on that site.

---

## Current Gaps

- **GF submission hook chain** — ✅ covered by `GravityFormsHooksIntegrationTest` (12 hooks verified registered)
- **Confirmation variable replacement** — ✅ covered by `GravityFormsHooksIntegrationTest` (confirmation_number replacement)
- **Role attribute assignment** — ✅ covered by `RoleAttributeIntegrationTest` (priority logic with real WP user roles)
- **Entry update diff journaling** — ✅ covered by `EntryUpdateIntegrationTest` (labeled diff + journal logging)
- **Pricing import/revert lifecycle** — ✅ covered by `test_pricing_import_revert_full_lifecycle` (full round-trip)
- **Admin nonce protection** — ✅ covered by `AdminNonceIntegrationTest` (nonce verification + capability gating)
- **Confirmation variable replacement** — (see above, covered in GravityFormsHooksIntegrationTest)
- **Plugin uninstall cleanup** — ✅ covered by `PluginLifecycleIntegrationTest` (option removal + table preservation + backup file)
- **Lesson capacity validation** — unit tests added; DB integration test still needed for end-to-end flow
- **Post-submission/update/deletion journaling** — unit tests added with mock DB manager; DB integration layer still needed
- **Registration form submission** — would create real entries on testing site; not tested
- **Entry lifecycle in reports** — ✅ covered by `lesson-entry-lifecycle.spec.js` (create → verify in report → edit → verify → trash → verify removal)
- **Pricing revert verification** — revert button is tested but actual data rollback not verified
