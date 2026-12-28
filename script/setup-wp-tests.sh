#!/bin/bash
# setup-wp-tests.sh — Set up a shared WordPress PHPUnit test environment.
#
# This script prepares the WordPress core files and test library needed to run
# database / integration tests (Layer 3) for any plugin in this repository.
# It does NOT run tests itself; each plugin invokes PHPUnit independently.
#
# Usage:
#   bash script/setup-wp-tests.sh
#
# Environment variables (all optional):
#   DB_NAME       Test database name          (default: wp_tests)
#   DB_USER       MySQL/MariaDB user          (default: root)
#   DB_PASS       MySQL/MariaDB password      (default: empty)
#   DB_HOST       MySQL/MariaDB host          (default: localhost)
#   WP_VERSION    WordPress version to install (default: latest)
#   WP_HARNESS_ROOT  Workspace root for all harness files (default: <repo>/.wp-harness)
#   WP_CORE_DIR   Where to install WP core    (default: $WP_HARNESS_ROOT/wordpress)
#   WP_TESTS_DIR  Where to install test lib   (default: $WP_HARNESS_ROOT/wordpress-tests-lib)
#   WP_DOWNLOAD_CACHE_DIR  Where downloaded archives are cached (default: $WP_HARNESS_ROOT/cache)

set -euo pipefail

# ── Configurable variables ────────────────────────────────────────────────────

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

# Keep every WordPress harness file inside the repo workspace instead of global
# /tmp, so parallel worktrees never collide and nothing is cleared on reboot.
# All paths preserve an explicit environment override.
WP_HARNESS_ROOT="${WP_HARNESS_ROOT:-$REPO_ROOT/.wp-harness}"

DB_NAME="${DB_NAME:-wp_tests}"
DB_USER="${DB_USER:-wp_tests}"
DB_PASS="${DB_PASS:-wp_tests}"
DB_HOST="${DB_HOST:-localhost}"
WP_VERSION="${WP_VERSION:-latest}"
WP_CORE_DIR="${WP_CORE_DIR:-$WP_HARNESS_ROOT/wordpress}"
WP_TESTS_DIR="${WP_TESTS_DIR:-$WP_HARNESS_ROOT/wordpress-tests-lib}"
export WP_DOWNLOAD_CACHE_DIR="${WP_DOWNLOAD_CACHE_DIR:-$WP_HARNESS_ROOT/cache}"

# ── Helper functions ──────────────────────────────────────────────────────────

info()  { echo "→ $*"; }
ok()    { echo "✔ $*"; }
warn()  { echo "⚠ $*"; }
fail()  { echo "✘ $*" >&2; exit 1; }

# Portable HTTP GET to stdout: prefers curl, falls back to wget.
http_get() {
  local url="$1"
  if command -v curl >/dev/null 2>&1; then
    curl -fsSL "$url"
  elif command -v wget >/dev/null 2>&1; then
    wget -q -O - "$url"
  else
    fail "Neither curl nor wget is available."
  fi
}

# Portable HTTP download to file.
download() {
  local url="$1" dest="$2"
  if command -v curl >/dev/null 2>&1; then
    curl -fsSL -o "$dest" "$url"
  elif command -v wget >/dev/null 2>&1; then
    wget -q -O "$dest" "$url"
  else
    fail "Neither curl nor wget is available."
  fi
}

# Run a mysql/mariadb command with the configured credentials.
run_mysql() {
  local mysql_cmd
  if command -v mysql >/dev/null 2>&1; then
    mysql_cmd=mysql
  elif command -v mariadb >/dev/null 2>&1; then
    mysql_cmd=mariadb
  else
    fail "Neither mysql nor mariadb client found."
  fi

  local args=(-u "$DB_USER")
  [[ -n "$DB_PASS" ]] && args+=(-p"$DB_PASS")
  [[ "$DB_HOST" != "localhost" ]] && args+=(-h "$DB_HOST")

  "$mysql_cmd" "${args[@]}" "$@"
}

# ── 1. Check dependencies ────────────────────────────────────────────────────

info "Checking dependencies..."

missing=()
command -v php   >/dev/null 2>&1 || missing+=(php)
command -v svn   >/dev/null 2>&1 || missing+=(svn)
{ command -v mysql >/dev/null 2>&1 || command -v mariadb >/dev/null 2>&1; } || missing+=(mysql/mariadb)
{ command -v curl  >/dev/null 2>&1 || command -v wget    >/dev/null 2>&1; } || missing+=(curl/wget)

if [[ ${#missing[@]} -gt 0 ]]; then
  fail "Missing required tools: ${missing[*]}"
fi

ok "All dependencies available."

# ── 2. Delegate to bin/install-wp-tests.sh if it exists ──────────────────────

BUNDLED_INSTALLER="$REPO_ROOT/bin/install-wp-tests.sh"

if [[ -x "$BUNDLED_INSTALLER" ]]; then
  info "Found $BUNDLED_INSTALLER — delegating setup..."
  bash "$BUNDLED_INSTALLER" "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_HOST" "$WP_VERSION"
  ok "Setup completed via bin/install-wp-tests.sh."

  echo ""
  echo "Next steps:"
  echo "  vendor/bin/phpunit -c gravity-forms-booking/phpunit.xml.dist"
  echo "  vendor/bin/phpunit -c gravity-group-lesson/phpunit.xml.dist"
  echo ""
  exit 0
fi

info "No bin/install-wp-tests.sh found — running built-in setup."

# ── 3. Resolve WordPress version ─────────────────────────────────────────────

if [[ "$WP_VERSION" == "latest" ]]; then
  info "Resolving latest WordPress version..."
  WP_VERSION=$(http_get "https://api.wordpress.org/core/version-check/1.7/" \
    | php -r 'echo json_decode(file_get_contents("php://stdin"))->offers[0]->version;')
  ok "Latest version: $WP_VERSION"
fi

# Map version to SVN tag path for the test library checkout.
if [[ "$WP_VERSION" == "trunk" || "$WP_VERSION" == "nightly" ]]; then
  WP_TESTS_TAG="trunk"
else
  WP_TESTS_TAG="tags/$WP_VERSION"
fi

# ── 4. Install WordPress core ────────────────────────────────────────────────

if [[ -f "$WP_CORE_DIR/wp-settings.php" ]]; then
  ok "WordPress core already present at $WP_CORE_DIR — skipping download."
else
  info "Downloading WordPress $WP_VERSION core..."
  mkdir -p "$WP_CORE_DIR"

  mkdir -p "$WP_DOWNLOAD_CACHE_DIR"
  local_archive="$WP_DOWNLOAD_CACHE_DIR/wordpress-${WP_VERSION}.tar.gz"
  if [[ ! -f "$local_archive" ]]; then
    download "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" "$local_archive"
  fi

  tar --strip-components=1 -xzf "$local_archive" -C "$WP_CORE_DIR"
  ok "WordPress core installed to $WP_CORE_DIR"
fi

# ── 5. Install WordPress test library ────────────────────────────────────────

mkdir -p "$WP_TESTS_DIR"

if [[ -f "$WP_TESTS_DIR/includes/functions.php" ]]; then
  ok "WordPress test library already present at $WP_TESTS_DIR — skipping checkout."
else
  info "Checking out WordPress test library ($WP_TESTS_TAG) via SVN..."
  svn co --quiet \
    "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/tests/phpunit/includes/" \
    "$WP_TESTS_DIR/includes"

  svn co --quiet \
    "https://develop.svn.wordpress.org/${WP_TESTS_TAG}/tests/phpunit/data/" \
    "$WP_TESTS_DIR/data"

  ok "Test library installed to $WP_TESTS_DIR"
fi

# ── 6. Generate wp-tests-config.php ──────────────────────────────────────────

WP_TESTS_CONFIG="$WP_TESTS_DIR/wp-tests-config.php"

info "Writing $WP_TESTS_CONFIG..."

cat > "$WP_TESTS_CONFIG" <<PHEOF
<?php
/* Auto-generated by setup-wp-tests.sh — do not edit manually. */

define( 'ABSPATH', '${WP_CORE_DIR}/' );

define( 'DB_NAME',     '${DB_NAME}' );
define( 'DB_USER',     '${DB_USER}' );
define( 'DB_PASSWORD', '${DB_PASS}' );
define( 'DB_HOST',     '${DB_HOST}' );
define( 'DB_CHARSET',  'utf8' );
define( 'DB_COLLATE',  '' );

\$table_prefix = 'wptests_';

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL',  'admin@example.org' );
define( 'WP_TESTS_TITLE',  'Test Blog' );
define( 'WP_PHP_BINARY',   'php' );
define( 'WPLANG',          '' );
PHEOF

ok "Test config written."

# ── 7. Create test database (if it does not exist) ───────────────────────────

info "Ensuring database '$DB_NAME' exists..."

if run_mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\`;" 2>/dev/null; then
  ok "Database '$DB_NAME' ready."
else
  info "Direct MySQL access failed — retrying with sudo (you may be prompted for your password)..."
  sudo_mysql_cmd=mysql
  if ! command -v mysql >/dev/null 2>&1; then
    sudo_mysql_cmd=mariadb
  fi

  if sudo "$sudo_mysql_cmd" -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\`;"; then
    ok "Database '$DB_NAME' ready (via sudo)."
  else
    warn "Could not create database '$DB_NAME'. Create it manually:"
    warn "  sudo mysql -e \"CREATE DATABASE IF NOT EXISTS \`$DB_NAME\`;\""
  fi
fi

# ── 8. Summary & next steps ──────────────────────────────────────────────────

echo ""
echo "============================================================"
echo "  WordPress test environment ready"
echo "============================================================"
echo "  WP core       : $WP_CORE_DIR"
echo "  Test library   : $WP_TESTS_DIR"
echo "  Test config    : $WP_TESTS_CONFIG"
echo "  Database       : $DB_NAME (user: $DB_USER @ $DB_HOST)"
echo "  WP version     : $WP_VERSION"
echo "============================================================"
echo ""
echo "Next steps — run PHPUnit for a plugin:"
echo ""
echo "  vendor/bin/phpunit -c gravity-forms-booking/phpunit.xml.dist"
echo "  vendor/bin/phpunit -c gravity-group-lesson/phpunit.xml.dist"
echo ""
echo "  Or via Composer (from a plugin directory):"
echo "    cd gravity-forms-booking && composer test"
echo ""
echo "  Environment variables for integration test bootstraps:"
echo "    export WP_CORE_DIR=$WP_CORE_DIR"
echo "    export WP_TESTS_DIR=$WP_TESTS_DIR"
echo ""
echo "Note:"
echo "  The WordPress test files live under the workspace harness root and"
echo "  persist across reboots. Re-run this script to recreate them:"
echo "    bash script/setup-wp-tests.sh"
echo ""
