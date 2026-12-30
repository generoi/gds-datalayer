#!/usr/bin/env bash
# Each real plugin in a process of its own. A plugin that isn't installed skips
# its tests, or fails them with --require-free or --require-commercial.
set -euo pipefail

for arg in "$@"; do
    case "$arg" in
        --require-free) export GDS_DATALAYER_REQUIRE_FREE=1 ;;
        --require-commercial) export GDS_DATALAYER_REQUIRE_COMMERCIAL=1 ;;
        *) echo "Unknown option: $arg" >&2; exit 2 ;;
    esac
done

failed=()
for entry in woocommerce:WooCommerce polylang:Polylang gravityforms:GravityForms; do
    plugin="${entry%%:*}"
    echo "==> ${plugin}"
    GDS_DATALAYER_REAL_PLUGIN="${plugin}" php -d memory_limit=1024M vendor/bin/phpunit --testsuite plugins "tests/Plugins/${entry#*:}Test.php" || failed+=("${plugin}")
done

if [ "${#failed[@]}" -gt 0 ]; then
    echo "Failed: ${failed[*]}" >&2
    exit 1
fi
