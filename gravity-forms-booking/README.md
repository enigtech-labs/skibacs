# Gravity Forms — Lodge Booking

A WordPress plugin for managing winter and summer lodge room bookings, integrated with Gravity Forms for form handling and Stripe for payments.

## Features

- **Seasonal Bookings** — For logged-in users; separate winter and summer lodge booking forms with independent configurations
- **Room Inventory** — Real-time room availability tracking with custom database tables
- **Date/Room Blocking** — Form to block specific dates or rooms from being booked; only administrators can use it
- **Dynamic Pricing** — Configurable member vs. non-member rates per season and occupant type (adult/child)
- **Payment Processing** — Stripe integration via Gravity Forms add-on
- **Email Confirmations** — Automated confirmation emails with reservation details and placeholder substitution
- **Door Code SMS** — SMS notifications to guests with door codes
- **Admin Dashboard** — Settings cards for managing door codes, inventory, pricing, and room specs
- **Reporting** — Lodge manager, reservation detail, room inventory, Forest Service, and parking lot reports; the parking lot report lists guest vehicles for a date range and downloads them as CSV or Excel

## Directory Structure

```
gravity-forms-booking/
├── booking-system.php          # Main plugin entry point
├── sample/                     # Sample settings for building and testing
├── include/                    # Core PHP classes
│   ├── gf-booking.php          #   Abstract booking form base
│   ├── gf-booking-winter.php   #   Winter booking handler
│   ├── gf-booking-summer.php   #   Summer booking handler
│   ├── gf-blocking.php         #   Date/room blocking
│   ├── cls-inventory.php       #   Room inventory manager
│   ├── cls-common.php          #   Shared utilities & pricing trait
│   ├── admin-toplevel.php      #   Top-level admin menu
│   ├── admin-room.php          #   Room settings admin
│   ├── admin-report.php        #   Report admin
│   ├── card-setting/           #   Settings card modules
│   └── report/                 #   Report modules
├── template/                   # PHP templates
│   ├── card/                   #   Settings card templates
│   └── report-*.php            #   Report display templates
├── asset/                      # JS and CSS
├── build/scoped/               # PHP-Scoper output (namespaced vendor)
└── scoper.inc.php              # PHP-Scoper configuration
```

## Configuration

The plugin reads its settings from `build/env/config.php`.

Key config values: form IDs for winter/summer/blocking forms, GravityView IDs, pricing tiers, and CC recipients for confirmation emails.

## Database Tables

Created automatically on plugin activation:

| Table | Purpose |
|-------|---------|
| `{prefix}_lrim_room_specifications` | Room types, capacities, and counts |
| `{prefix}_lrim_room_inventory` | Current availability by date and room |
| `{prefix}_lrim_journal` | Transaction log for debugging |
| `{prefix}_lrim_reservation_journal` | Reservation audit trail |

## Build

```bash
# From the folder that holds the plugins. Run "composer install" in the plugin first.
script/build.sh gravity-forms-booking
```

This creates, in `build/`:

- `scoped/`: the shared `skibacs-core/` classes in the namespace `skibacs\lodge\core`, so
  that they do not conflict with other plugins
- `env/`: sample settings, copied from `sample/env/`

The samples are invented and only for building and testing. For a real site,
replace `build/env/` with your own files.

## Dependencies

- WordPress 5.0+
- Gravity Forms + Stripe add-on
- GravityView (for edit-entry views)
- PHP-Scoper (dev, via Composer)
