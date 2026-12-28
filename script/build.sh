#!/usr/bin/env bash
# Build the plugins with sample data.
#
# Usage: script/build.sh [plugin...]      (default: all plugins)
#
# For each plugin this creates:
#   build/scoped  the skibacs-core library in the plugin's own PHP namespace
#   build/env     sample settings, from sample/env
#   build/form    sample form files, from sample/form (lesson plugins)
#
# Build all plugins before running tests: some private lesson tests read the
# form of the group lesson plugin. Run "composer install" in each plugin first.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# PHP namespace of the library copy in each plugin.
declare -A NAMESPACE=(
  [gravity-forms-booking]='skibacs\lodge\core'
  [gravity-group-lesson]='skibacs\core'
  [gravity-private-lesson]='skibacs\coaching\core'
)

build_library() {
  local dir="$ROOT/$1" prefix="${NAMESPACE[$1]}" tmp
  [[ -x "$dir/vendor/bin/php-scoper" ]] || {
    echo "Missing $1/vendor/bin/php-scoper. Run 'composer install' in $1." >&2
    return 1
  }
  tmp="$(mktemp -d "$dir/.tmp.XXXXXX")"
  # shellcheck disable=SC2064
  trap "rm -rf '${tmp:?}'" EXIT

  cp -aL "$dir/lib" "$tmp/"
  cp "$dir/scoper.inc.php" "$tmp/"
  (cd "$tmp" && "$dir/vendor/bin/php-scoper" add-prefix --output-dir=build)

  find "$tmp/build" -type f -name '*.php' -print0 |
    xargs -0 sed -i "s/^\s*namespace\s\+core\s*;/namespace ${prefix//\\/\\\\};/"

  # Add the WordPress ABSPATH guard to files that do not have it.
  find "$tmp/build" -type f -name '*.php' -print0 |
    { xargs -0 grep -LZ 'ABSPATH' || true; } |
    xargs -0 -r sed -i '/^<?php$/a\if (!\\defined('"'"'ABSPATH'"'"')) { exit; }'

  mkdir -p "$dir/build"
  rm -rf "${dir:?}/build/scoped"
  mv "$tmp/build" "$dir/build/scoped"
}

copy_samples() {
  local dir="$ROOT/$1" kind
  for kind in env form; do
    rm -rf "${dir:?}/build/${kind:?}"
    if [[ -d "$dir/sample/$kind" ]]; then
      cp -R "$dir/sample/$kind" "$dir/build/$kind"
    fi
  done
}

if [[ $# -eq 0 ]]; then
  set -- gravity-forms-booking gravity-group-lesson gravity-private-lesson
fi

for plugin in "$@"; do
  [[ -n "${NAMESPACE[$plugin]:-}" ]] || { echo "Unknown plugin: $plugin" >&2; exit 1; }
  echo "Building $plugin with sample data..."
  (build_library "$plugin")
  copy_samples "$plugin"
done
echo "Build completed."
