# Private-Lesson Normalized Name Mapping

Stable, code-friendly identifiers for every lesson choice exposed in the
private-lesson Gravity Form. Reports, capacity limits, and analytics
reference the **slug** rather than the raw label, which can change
between seasons.

## Source of truth

- Seed data: `build/env/lesson-catalog.json` ([sample](../sample/env/lesson-catalog.json))
- Runtime store: WordPress option `pl_lesson_catalog` (seeded from JSON on first load).
- Admin UI: **Private Lesson → Lesson Management** card pages
  *(label/category/duration/time_slot)* and *(limit)*.

## Category selects

The four selects on page 1 are mutually exclusive: Gravity Forms
conditional logic surfaces only the select that matches the
household's chosen Discipline + single-day vs multi-day combo. The
parent-select short-name is referenced by `lessons[].select`.

| Select short-name | Sport     | Duration   |
| ----------------- | --------- | ---------- |
| `priv_ski` | ski       | single-day |
| `priv_sb` | snowboard | single-day |
| `multi_ski` | ski       | multi-day |
| `multi_sb` | snowboard | multi-day |

## Lesson catalog

Limits default to `1` until edited in the admin UI. Updating choice
text in the live form should be reflected by editing `label` here.

| Slug | Select | Sport | Duration | Time slot | Limit | Label |
| ---- | ------ | ----- | -------- | --------- | ----- | ----- |
| `ski_jan10` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 10 |
| `ski_jan11` | `priv_ski` | ski | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Jan. 11 |
| `ski_jan17` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 17 |
| `ski_jan18` | `priv_ski` | ski | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Jan. 18 |
| `ski_jan24` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 24 |
| `ski_jan25` | `priv_ski` | ski | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Jan. 25 |
| `ski_jan31` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 31 |
| `ski_feb01` | `priv_ski` | ski | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Feb. 1 |
| `ski_feb07` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1 -3:15 on Feb. 7 |
| `ski_feb08` | `priv_ski` | ski | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Feb. 8 |
| `ski_feb14` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1 - 3:15 AM on Feb. 14 |
| `ski_feb15` | `priv_ski` | ski | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30 PM on Feb. 15 |
| `ski_feb21` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Feb. 21 |
| `ski_feb28` | `priv_ski` | ski | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Feb. 28 |
| `ski_waitlist` | `priv_ski` | ski | single-day | — | 1 | Waitlist |
| `sb_jan10` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 10 |
| `sb_jan11` | `priv_sb` | snowboard | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Jan. 11 |
| `sb_jan17` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 17 |
| `sb_jan18` | `priv_sb` | snowboard | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Jan. 18 |
| `sb_jan24` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 24 |
| `sb_jan25` | `priv_sb` | snowboard | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Jan. 25 |
| `sb_jan31` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Jan. 31 |
| `sb_feb01` | `priv_sb` | snowboard | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Feb. 1 |
| `sb_feb07` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Feb. 7 |
| `sb_feb08` | `priv_sb` | snowboard | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Feb. 8 |
| `sb_feb14` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Feb. 14 |
| `sb_feb15` | `priv_sb` | snowboard | single-day | Sunday Afternoon | 1 | Sunday 1:15-3:30PM on Feb. 15 |
| `sb_feb21` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Feb. 21 |
| `sb_feb28` | `priv_sb` | snowboard | single-day | Saturday Afternoon | 1 | Saturday 1-3:15PM on Feb. 28 |
| `sb_waitlist` | `priv_sb` | snowboard | single-day | — | 1 | Waitlist |
| `multi_ski_jan09` | `multi_ski` | ski | multi-day | Friday Evening | 1 | Friday Evening - 7:00-9:15pm beginning on Jan. 9 for 3 consecutive weeks |
| `multi_ski_jan30` | `multi_ski` | ski | multi-day | Friday Evening | 1 | Friday Evening - 7:00-9:15pm beginning on Jan. 30 for 3 consecutive weeks |
| `multi_ski_jan10` | `multi_ski` | ski | multi-day | Saturday Afternoon | 1 | Saturday Afternoon - 1:00 - 3:15pm beginning on Jan.10 for 3 consecutive weeks |
| `multi_ski_jan31` | `multi_ski` | ski | multi-day | Saturday Afternoon | 1 | Saturday Afternoon - 1:00 - 3:13 pm beginning on Jan. 31 for 3 consecutive weeks |
| `multi_ski_jan11` | `multi_ski` | ski | multi-day | Sunday Afternoon | 1 | Sunday Afternoons - 1:15-3:30pm beginning on Jan. 11 for 3 consecutive weeks |
| `multi_ski_feb01` | `multi_ski` | ski | multi-day | Sunday Afternoon | 1 | Sunday Afternoons - 1:15-3:30 beginning on Feb. 1 for 3 consecutive weeks |
| `multi_ski_waitlist` | `multi_ski` | ski | multi-day | — | 1 | Waitlist - add session your interest in the comments |
| `multi_sb_jan09` | `multi_sb` | snowboard | multi-day | Friday Evening | 1 | Friday Evening - 7:00pm beginning on Jan. 9 for 3 consecutive weeks |
| `multi_sb_jan30` | `multi_sb` | snowboard | multi-day | Friday Evening | 1 | Friday Evening - 7:00pm beginning on Jan. 30 for 3 consecutive weeks |
| `multi_sb_jan10` | `multi_sb` | snowboard | multi-day | Saturday Afternoon | 1 | Saturday Afternoon - 1:00-3:15 beginning on Jan. 10 for 3 consecutive weeks |
| `multi_sb_jan31` | `multi_sb` | snowboard | multi-day | Saturday Afternoon | 1 | Saturday Afternoon - 1:00-3:15 beginning on Jan. 31 for 3 consecutive weeks |
| `multi_sb_jan11` | `multi_sb` | snowboard | multi-day | Sunday Afternoon | 1 | Sunday Afternoon - 1:15-3:30 beginning on Jan. 11 for 3 consecutive weeks |
| `multi_sb_feb01` | `multi_sb` | snowboard | multi-day | Sunday Afternoon | 1 | Sunday Afternoon - 1:15-3:30 beginning on Feb. 1 for 3 consecutive weeks |
| `multi_sb_waitlist` | `multi_sb` | snowboard | multi-day | — | 1 | Waitlist |

## Slug convention

- Single-day ski: `ski_<datetoken>` (e.g. `ski_jan10`).
- Single-day snowboard: `sb_<datetoken>`.
- Multi-day ski/snowboard: `multi_<sport>_<datetoken>` (`multi_` prefix
  retained to avoid collision with single-day slugs that share a date).
- Waitlists: `<prefix>_waitlist` (`ski_waitlist`, `sb_waitlist`,
  `multi_ski_waitlist`, `multi_sb_waitlist`).
- Slugs are stable. If a choice changes date or time, **add a new slug**
  rather than renaming an existing one — historical entries reference
  the old slug.

## Updating

1. Edit the `lesson-catalog.json` of the site for its defaults (new lessons, new
   season). Bump entries; never rename a slug.
2. Generate the field map again only if the parent-select short names change.
   The lesson catalog is loaded at PHP runtime and does not feed into
   `fields_meta.php`.
3. Visit **Private Lesson → Lesson Management** to override label,
   category, duration, time_slot, and limit per environment.
