# Gravity Forms — Private Lesson Registration

A WordPress plugin for managing private and household ski lesson registrations with role-based pricing, capacity limits, and waitlisting, built on Gravity Forms.

## Features

- **Group Registration** — Register multiple students (adults, youth) in a single form submission
- **Role-Based Pricing** — Dynamic pricing tiers based on Paid Memberships Pro roles (member, instructor, guest)
- **Capacity Management** — Per-timeslot enrollment limits with automatic waitlisting
- **Inventory Tracking** — Real-time student counts by section, time slot, and age group
- **Admin Dashboard** — Settings cards for pricing, capacity limits, lesson names, and advanced options
- **Reporting** — Class rosters, registration summaries, ability/age breakdowns, waitlist management

## Directory Structure

```
gravity-private-lesson/
├── private-lesson-registration.php # Main plugin entry point
├── sample/                     # Sample settings and form for building and testing
├── include/                    # Core PHP classes
│   ├── gf-private-lesson.php           #   Main form handler (registration logic)
│   ├── cls-common.php          #   Inventory calculator
│   ├── cls-my-session.php      #   Session & field mapping
│   ├── cls-my-database.php     #   Database manager
│   ├── admin-*.php             #   Admin pages (lesson, system, report, toplevel)
│   ├── card-setting/           #   Settings card modules
│   └── report/                 #   Report modules (8 report types)
├── template/                   # PHP templates
│   ├── card/                   #   Settings card templates
│   └── lesson-report-*.php     #   Report display templates
├── asset/                      # JS and CSS
├── build/
│   ├── scoped/                 # PHP-Scoper output (namespaced vendor)
│   └── form/                   # Generated form metadata
│       ├── fields_meta.php     #   Auto-generated field map
│       └── private-lesson-autogen.json   #   Gravity Forms JSON export
└── scoper.inc.php              # PHP-Scoper configuration
```

## Configuration

The settings in `build/env/config.php` define:

- **Form ID** — Gravity Forms form used for registration
- **Role Attributes** — Maps PMP membership roles to pricing tiers and max group sizes
- **Pricing** — Per-timeslot rates for each tier (member, instructor, guest)
- **Capacity Limits** — Max students per lesson time slot

The first lesson catalog and prices are next to it, in `lesson-catalog.json` and
`lesson-pricing.json`.

## Reports

| Report | Description |
|--------|-------------|
| Class Report | Per-student class listing by time slot |
| Registration Summary | Aggregate registration counts |
| Registration Detail | Full enrollment details |
| Ability Summary | Skill/ability level breakdown |
| Age Summary | Age group demographics |
| Waitlist | Waiting list status and management |

## Build

```bash
# From the folder that holds the plugins. Run "composer install" in the plugin first.
script/build.sh gravity-private-lesson
```

This creates, in `build/`:

- `scoped/`: the shared `skibacs-core/` classes in the namespace `skibacs\coaching\core`, so
  that they do not conflict with other plugins
- `env/`: sample settings, copied from `sample/env/`
- `form/`: a sample form and its field map, copied from `sample/form/`

The samples are invented and only for building and testing. For a real site,
replace `build/env/` and `build/form/` with your own files.

## Dependencies

- WordPress 5.0+
- Gravity Forms
- Paid Memberships Pro (for role-based pricing)
- PHP-Scoper (dev, via Composer)
