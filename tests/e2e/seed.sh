#!/usr/bin/env bash
# wp-env activates plugins side by side, and one can undo another's.
set -euo pipefail

# Polylang opens its setup wizard once, which would end the next command.
wp transient delete pll_activation_redirect --skip-plugins >&2
wp plugin activate --all --exclude=hello >&2
wp eval-file tests/e2e/seed.php "$1"
