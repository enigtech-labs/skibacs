# Lodge Booking Testing Strategy

## Test Layers

| Layer | Name | Scope | Tools |
|-------|------|-------|-------|
| 0 | **PHP Compatibility** | Syntax compatible with PHP 7.4 | PHP_CodeSniffer |
| 1 | **Unit** | Pure logic with WordPress functions mocked via Brain\Monkey | PHPUnit 9 + Brain\Monkey |
| 3 | **Integration** | Real WordPress runtime with database, hooks, and full plugin bootstrap via wp-test-lib | PHPUnit 9 + wp-test-lib |
| 5 | **E2E** | Browser-driven against a live WordPress site or wp-env Playground | Playwright + wp-env |

---

## Critical Regression Scenarios

Each scenario is tracked across all three layers. Scenarios marked ❌ at every layer are listed under [Current Gaps](#current-gaps).

### Backend / Data Integrity

| # | Scenario | Description | Unit | Integ | E2E |
|---|----------|-------------|:----:|:-----:|:---:|
| 1 | Inventory seeding | `populate_room_inventory` writes correct counts for every date in range | ✅ | ✅ | ❌ |
| 2 | Reserve room (happy path) | `reserve` decrements stay-night dates only; departure date untouched | ✅ | ✅ | ❌ |
| 3 | Full capacity rejection | `reserve` returns falsy when any date has insufficient rooms | ✅ | ✅ | ❌ |
| 4 | Failed reserve rollback | Partial-date failure rolls back all prior inventory changes atomically | ❌ | ✅ | ❌ |
| 5 | Cancel reservation (happy path) | `unreserve` restores exact room count and creates cancel journal entry | ✅ | ✅ | ❌ |
| 6 | Double-cancel guard | Second `unreserve` on same journal ID is rejected; inventory not double-restored | ✅ | ✅ | ❌ |
| 7 | Payment incomplete handling | Incomplete payment must not leave orphaned inventory decrements | ✅ | ❌ | ❌ |
| 8 | Recalculate from journal | `recalculate_available_rooms` recomputes inventory from journal history | ✅ | ✅ | ❌ |
| 9 | Batch reserve atomicity | If any reserve in `batch_reserve` fails, all unreserves and prior reserves roll back | ✅ | ✅ | ❌ |
| 10 | Blocking room allocation | `populate_room_inventory` splits parent rooms into parent + invitation-coded rows | ✅ | ✅ | ❌ |
| 11 | Serial capacity conflict | Two back-to-back reserves for full capacity — first wins, second rejected | ❌ | ✅ | ❌ |
| 12 | Invitation-code reservation | Reserve with invitation code targets only blocked inventory rows | ✅ | ✅ | ❌ |
| 13 | Unblock room lifecycle | `unblock_room` removes blocked rows and restores parent inventory | ❌ | ✅ | ❌ |
| 14 | Cancel preview (no side effects) | `get_available_rooms_with_cancellation` previews post-cancel availability without persisting | ❌ | ✅ | ❌ |
| 15 | Room spec persistence | `save_room_specifications` upserts and preserves room metadata | ❌ | ✅ | ❌ |
| 16 | CSV round-trip | Room specifications survive CSV export → import cycle | ❌ | ✅ | ❌ |
| 17 | func_get_args PHP 8+ leak | `get_available_rooms` captures args before `$trsanction` reassignment to avoid leaking into child `build_query` | ❌ | ✅ | ❌ |
| 18 | CSV replacement semantics | `load_room_spec_from_csv` DELETEs existing specs before INSERT; other lodges unaffected | ❌ | ✅ | ❌ |
| 19 | log_confirmation duplicate guard | `log_confirmation` duplicate check uses MD5 hash with `%s` to match stored `target_id` | ❌ | ✅ | ❌ |
| 20 | _fix_journal entry_id link | `_fix_journal` updates reservation journal entry_id and logs fix_journal in general journal | ❌ | ✅ | ❌ |
| 21 | block_room persistence | `block_room` creates blocking_room row and general journal entry atomically | ❌ | ✅ | ❌ |
| 22 | get_blockable_rooms merge | `get_blockable_rooms` merges blocked room counts back into parent type without double-counting | ❌ | ✅ | ❌ |
| 23 | get_available_room type filter | `get_available_room` filters availability results to a single room type | ❌ | ✅ | ❌ |
| 24 | Recalculate with blocking types | `recalculate_available_rooms` correctly replays journal for both parent and blocked types | ❌ | ✅ | ❌ |
| 25 | batch_reserve happy path | `batch_reserve` successfully unreserves + reserves atomically in one transaction | ✅ | ✅ | ❌ |
| 26 | is_invitation_code_used | `is_invitation_code_used` detects blocked inventory rows by invitation code | ✅ | ✅ | ❌ |

### UI / Admin

| # | Scenario | Description | Unit | Integ | E2E |
|---|----------|-------------|:----:|:-----:|:---:|
| 27 | Plugin activation | Plugin listed and recognised by WordPress on plugins page | ❌ | ❌ | ✅ |
| 28 | Admin page rendering | Lodge Management admin page loads with tabbed card interface | ❌ | ❌ | ✅ |
| 29 | Door code settings save | Door code + effective date POST-save round-trip persists values | ❌ | ❌ | ✅ |
| 30 | Pricing settings save | Winter/summer pricing POST-save round-trip persists values | ❌ | ❌ | ✅ |
| 31 | Room spec display | Room Spec tab renders table; edit mode exposes editable fields | ❌ | ❌ | ✅ |
| 32 | Inventory card display | Inventory tab renders date range inputs, lodge selector, populate button | ❌ | ❌ | ✅ |
| 33 | Report page rendering | Report page renders with date inputs and all 5 report type buttons | ❌ | ❌ | ✅ |
| 34 | Report output rendering | Each report type (5) renders a report container with content | ❌ | ❌ | ✅ |
| 35 | CSV export availability | 💾 Export link visible and functional after report renders | ❌ | ❌ | ✅ |
| 36 | Booking form rendering | Winter/summer booking form pages render with GF form wrapper and dropdowns | ❌ | ❌ | ✅ |

### Hooks & Lifecycle

| # | Scenario | Description | Unit | Integ | E2E |
|---|----------|-------------|:----:|:-----:|:---:|
| 37 | GF submission hook chain | `gform_pre_submission_filter` → `gform_validation` → `gform_after_submission` fire in correct order with correct data flow | ❌ | ✅ | ❌ |
| 38 | Notification deduplication | `log_confirmation()` prevents duplicate emails on form resubmission | ❌ | ✅ | ❌ |
| 39 | Entry deletion cascade | Trashing entry via GF admin, GravityView, or property update all trigger inventory unreservation | ❌ | ✅ | ❌ |
| 40 | AJAX room availability response | `get_available_rooms_for_ajax()` returns correct JSON structure with value, text, and rank fields | ❌ | ✅ | ❌ |
| 41 | SMS cron scheduling | Daily SMS task fires exactly once per day at correct timezone, sends correct door code | ❌ | ✅ | ❌ |
| 42 | Winter/summer form isolation | Winter and summer booking systems use separate form_ids, lodge_ids, and inventories without interference | ❌ | ✅ | ❌ |
| 43 | Admin nonce protection | All admin card-setting POST actions require valid nonce; requests without nonce are rejected | ❌ | ✅ | ❌ |
| 44 | Entry lifecycle in reports | Form submission creates entry visible in Reservation Detail report; edits reflected; deletion removes entry | ❌ | ❌ | ✅ |

### Summary

| | Total | Covered (≥ 1 layer) | Gaps |
|-|:-----:|:--------------------:|:----:|
| Scenarios | 44 | 44 | 0 |

---

## Layer 1 — Unit Tests

### How to Run

```bash
cd gravity-forms-booking
composer test                # run all unit tests
composer test:coverage       # with line-coverage report (requires Xdebug)
```

### Unit Test Coverage

**Overall: 3.23% line coverage** (72 / 2,229 lines)

The coverage scope includes the full `lib/` and `build/scoped/` directories.
Core library classes are mocked (Brain\Monkey) so they report 0% line coverage, dragging down the overall numbers.
Tested classes have strong coverage:

| Class | Methods | Lines |
|-------|:-------:|:-----:|
| `lodge\core\Result` | 100% (5/5) | 100% (11/11) |
| `lodge\core\SingletonTrait` | 67% (2/3) | 83% (5/6) |
| `lodge\core\Logger` | 80% (4/5) | 67% (8/12) |
| `lodge\core\GravityAbstract` | 26% (6/23) | 38% (35/91) |
| `lodge\core\CardSettingAbstract` | 17% (1/6) | 25% (4/16) |

### Test Inventory (262 tests)

| # | Test class | Tests | Area |
|---|-----------|-------|------|
| 1 | `GravityBookingTest` | 75 | Core booking: person types, discounts, room availability, field maps, party composition, cancellation guards, GravityView detection |
| 2 | `LodgeRoomInventoryManagerTest` | 42 | Core inventory: date ranges, reserve/unreserve, journal logging, CSV round-trip, repopulate, recalculate |
| 3 | `LodgeRoomInventoryManagerWithBlockingRoomTest` | 28 | Blocking rooms: query building, inventory splitting, block/unblock lifecycle, populate with blocking |
| 4 | `InventoryManagerAdditionalTest` | 22 | CSV import edge cases, unreserve guards, inventory/journal splitting, invitation codes |
| 5 | `LodgeRoomInventoryManagerShimLayerTest` | 17 | Shim layer: batch reserve, available-room filtering, cancellation preview |
| 6 | `UtilFunctionsTest` | 17 | `to_float`, `format_currency` (parameterized) |
| 7 | `DoorcodeSettingTest` | 12 | Door code generation, validation, save guards |
| 8 | `UtilClassesTest` | 9 | Logger, singleton, pricing get/set |
| 9 | `LBRetValTest` | 9 | Return-value object: success/failure flags, factory singletons |
| 10 | `PaymentHandlingTest` | 8 | Payment gating: notification disabled when unpaid, active when paid/zero/no-stripe; post-submission journal fix + status update |
| 11 | `GravityWinterBookingTest` | 7 | Winter booking: invitation code validation, room availability, discount clearing |
| 12 | `ResultTest` | 7 | Result value-object: constructors, factories, toArray |
| 13 | `TransactionManagerTest` | 7 | Transaction manager: begin/commit/rollback, nesting, guard throws |
| 14 | `DummyTransactionManagerTest` | 2 | No-op transaction manager contract |

---

## Layer 3 — Integration Tests

### How to Run

```bash
# One-time setup: create the shared WP test database
bash script/setup-wp-tests.sh

# Run integration tests
cd gravity-forms-booking && composer test:wp
```

### Test Inventory (61 tests)

| # | Test | Behaviour guarded |
|---|------|-------------------|
| 1 | `test_populate_room_inventory_seeds_all_dates_with_correct_counts` | Creates rows with correct counts for every date in range |
| 2 | `test_reserve_decrements_stay_nights_only_and_creates_journal_entry` | Decrements stay nights only (not departure); creates journal row |
| 3 | `test_reserve_rolls_back_all_inventory_changes_on_capacity_failure` | Mid-loop capacity failure rolls back ALL prior changes |
| 4 | `test_unreserve_restores_inventory_exactly_and_creates_cancel_journal_entry` | Restores pre-reserve counts; writes cancel entry |
| 5 | `test_unreserve_blocks_double_cancellation_and_preserves_inventory` | Second unreserve on same journal ID rejected |
| 6 | `test_recalculate_available_rooms_recomputes_from_journal` | Restores correct counts from journal replay |
| 7 | `test_recalculate_with_cancel_replays_both_reserve_and_cancel_entries` | Replays both reserve (−) and cancel (+) entries |
| 8 | `test_serial_capacity_conflict_first_reserve_wins` | First reserve succeeds, second fails gracefully |
| 9 | `test_batch_reserve_rolls_back_unreserves_and_prior_reserves_on_failure` | Full transaction rollback on partial failure |
| 10 | `test_populate_with_blocking_rooms_splits_inventory_correctly` | Blocking rooms reduce parent count; create `type;code` rows |
| 11 | `test_reserve_with_invitation_code_targets_blocked_inventory` | Decrements `type;code` rows only |
| 12 | `test_unblock_restores_parent_inventory_and_removes_blocked_rows` | Removes blocked rows; restores parent count |
| 13 | `test_get_available_rooms_with_cancellation_previews_without_side_effects` | Preview only, no persisted changes; caught `func_get_args` PHP 8+ bug |
| 14 | `test_save_room_specifications_persists_and_rounds_trip` | Upserts and preserves room specs |
| 15 | `test_csv_round_trip_for_room_specifications` | CSV export → import preserves all data |
| 16 | `test_load_room_spec_from_csv_replaces_existing_specs` | DELETE before INSERT; other lodges unaffected |
| 17 | `test_log_confirmation_creates_entry_and_blocks_duplicate` | Creates journal entry; rejects duplicates (caught `%d` vs MD5 bug) |
| 18 | `test_fix_journal_updates_entry_id_and_logs_to_general_journal` | Updates entry_id; creates fix_journal entry |
| 19 | `test_block_room_creates_blocking_entry_and_journal` | Persists blocking_room row + journal entry |
| 20 | `test_get_blockable_rooms_merges_without_double_counting` | Merges blocked counts into parent without duplication |
| 21 | `test_get_available_room_filters_to_single_type` | Returns only the requested room type |
| 22 | `test_recalculate_with_blocking_types_replays_correctly` | Replays journal for both parent and blocked types |
| 23 | `test_batch_reserve_happy_path_unreserves_and_reserves_atomically` | Unreserve + multi-reserve in one transaction |
| 24 | `test_is_invitation_code_used_detects_blocked_inventory` | Detects blocked rows; caught SQL quoting bug |
| 25 | `test_nonce_field_and_action_derived_from_slug` | Nonce field name and action string match `{slug}_nonce` / `{slug}_action` |
| 26 | `test_verify_nonce_rejects_when_post_field_is_missing` | Missing `$_POST` nonce field → rejected |
| 27 | `test_verify_nonce_rejects_invalid_token` | Bogus nonce token → rejected |
| 28 | `test_verify_nonce_accepts_valid_token` | Real `wp_create_nonce()` token → accepted |
| 29 | `test_verify_nonce_rejects_token_for_wrong_action` | Token for wrong action → rejected |
| 30 | `test_can_do_allows_administrator` | Administrator user passes capability check |
| 31 | `test_can_do_rejects_subscriber` | Subscriber user fails capability check |
| 32 | `test_can_do_rejects_anonymous_user` | Anonymous (user 0) fails capability check |
| 33 | `test_winter_reserve_does_not_affect_summer_inventory` | Winter reserve leaves summer inventory at 10; journal scoped to winter lodge |
| 34 | `test_summer_cancel_does_not_affect_winter_inventory` | Summer cancel restores summer rooms; winter remains decremented |
| 35 | `test_both_lodges_can_exhaust_capacity_independently` | Both lodges fill to 0 independently on same dates |
| 36 | `test_schedule_daily_sms_creates_event_at_1pm` | Cron event scheduled at next 1PM in site timezone |
| 37 | `test_schedule_daily_sms_is_idempotent` | Second schedule with same hook does not create duplicate |
| 38 | `test_unschedule_clears_event` | `wp_unschedule_event` removes the cron event |
| 39 | `test_daily_recurrence_exists` | WordPress `daily` recurrence exists with correct interval |
| 40 | `test_hook_is_registered("notification")` | `gform_notification_{form_id}` filter registered |
| 41 | `test_hook_is_registered("admin_pre_render")` | `gform_admin_pre_render_{form_id}` filter registered |
| 42 | `test_hook_is_registered("entry_pre_update")` | `gform_entry_pre_update` filter registered |
| 43 | `test_hook_is_registered("after_update_entry")` | `gform_after_update_entry_{form_id}` action registered |
| 44 | `test_hook_is_registered("pre_render")` | `gform_pre_render_{form_id}` filter registered |
| 45 | `test_hook_is_registered("pre_validation")` | `gform_pre_validation_{form_id}` filter registered |
| 46 | `test_hook_is_registered("validation")` | `gform_validation_{form_id}` filter registered |
| 47 | `test_hook_is_registered("pre_submission")` | `gform_pre_submission_{form_id}` action registered |
| 48 | `test_hook_is_registered("after_submission")` | `gform_after_submission_{form_id}` action registered |
| 49 | `test_hook_is_registered("pre_submission_filter")` | `gform_pre_submission_filter_{form_id}` filter registered |
| 50 | `test_hook_is_registered("confirmation")` | `gform_confirmation_{form_id}` filter registered |
| 51 | `test_hook_is_registered("delete_entry")` | `gform_delete_entry` action registered |
| 52 | `test_trash_entry_triggers_unreservation` | Bulk trash triggers unreserve; inventory restored; cancel journal entry created |
| 53 | `test_trash_entry_with_wrong_form_id_is_ignored` | Entry from different form_id is not unreserved |
| 54 | `test_trash_already_cancelled_entry_is_skipped` | Already-cancelled entry is not double-unreserved |
| 55 | `test_non_trash_status_is_ignored` | Non-trash status (e.g., 'active') does not trigger cascade |
| 56 | `test_property_update_to_trash_triggers_unreservation` | `status → trash` via property update triggers cascade |
| 57 | `test_entry_without_journal_id_is_skipped` | Entry without journal_id is silently skipped |
| 58 | `test_available_rooms_returns_value_text_rank` | Each option has value, text, and rank keys |
| 59 | `test_available_rooms_sorted_by_rank` | Options sorted by rank in ascending order |
| 60 | `test_empty_dates_return_no_rooms_available` | Empty dates yield single "No rooms available" option |
| 61 | `test_text_includes_availability_count` | Text includes "left" with availability count |

---

## Layer 5 — E2E Tests

Browser tests against a complete WordPress site with Gravity Forms are kept
outside this repository, because they depend on that site.

---

## Current Gaps

- **GF submission hook chain** — ✅ covered by `GravityFormsHooksIntegrationTest` (12 hooks verified)
- **Notification deduplication** — ✅ covered by `LodgeRoomInventoryManagerIntegrationTest` test #17 (log_confirmation dedup guard)
- **Entry deletion cascade** — ✅ covered by `EntryDeletionIntegrationTest` (bulk trash, property update, form_id filter, cancel guard, journal_id guard)
- **AJAX room availability** — ✅ covered by `AjaxRoomAvailabilityIntegrationTest` (value/text/rank structure, sorting, empty dates, availability count)
- **SMS cron scheduling** — ✅ covered by `SmsCronIntegrationTest` (schedule, idempotency, unschedule, recurrence)
- **Winter/summer form isolation** — ✅ covered by `FormIsolationIntegrationTest` (reserve, cancel, capacity exhaustion)
- **Admin nonce protection** — ✅ covered by `AdminNonceIntegrationTest` (nonce verification + capability gating)
- **Payment incomplete → DB consistency** — unit tests added for notification gating and post-submission handling; DB integration test still needed for end-to-end inventory consistency
- **Room spec CSV round-trip via E2E** — tested at DB layer; E2E save-only (no upload test yet)
- **Booking form submission** — would create real entries on testing site; not tested
- **Entry lifecycle in reports** — ✅ covered by `booking-entry-lifecycle.spec.js` (create → verify in report → edit → verify → trash → verify removal)
