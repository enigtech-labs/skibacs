# Testing Commands

All commands are run from the `gravity-private-lesson/` directory unless noted otherwise.

## Quick Reference

| Command | What it runs |
|---------|-------------|
| `composer test` | Unit tests (Layer 1) |
| `composer test:coverage` | Unit tests with coverage report |
| `composer test:wp` | DB integration tests (Layer 3) |
| `composer test:compat` | PHP 8.3 compatibility check |

## Unit Tests

```bash
composer test
```

Runs all unit tests via PHPUnit using the default `phpunit.xml.dist` config. These tests use mocked WordPress functions and do **not** require a database.

### With coverage report

```bash
composer test:coverage
```

Same as above but outputs a text coverage summary. Requires Xdebug or PCOV to be enabled.

### Filter a specific test

```bash
vendor/bin/phpunit --filter='test_method_name'
```

## DB Integration Tests (Layer 3)

```bash
composer test:wp
```

Runs integration tests against a real WordPress + MySQL environment using `phpunit.integration.xml.dist`.

### Prerequisites

1. **MySQL** must be running with a `wp_tests` database and user:
   ```
   User:     wp_tests
   Password: wp_tests
   Database: wp_tests
   ```

2. **WordPress test library**. From the folder that holds the plugins:
   ```bash
   bash script/setup-wp-tests.sh
   export WP_CORE_DIR="$PWD/.wp-harness/wordpress"
   export WP_TESTS_DIR="$PWD/.wp-harness/wordpress-tests-lib"
   ```
   This downloads WordPress and its test library to `.wp-harness/`.

### Filter a specific integration test

```bash
vendor/bin/phpunit -c phpunit.integration.xml.dist --filter='test_method_name'
```

## PHP 7.4 Compatibility Check

```bash
composer test:compat
```

Uses PHP_CodeSniffer with the PHPCompatibility standard to scan all files in `include/` for syntax or functions incompatible with PHP 7.4.

## Browser Tests of the Filters

`tests/Browser/` holds small Playwright tests that need no WordPress site. From
the folder that holds the plugins:

```bash
npm install && npx playwright install chromium   # first time only
npm run test:browser
```

Browser tests against a complete WordPress site with Gravity Forms are kept
outside this repository, because they depend on that site.

## Running Everything

```bash
composer test && composer test:wp && composer test:compat
```
