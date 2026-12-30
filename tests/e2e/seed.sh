#!/usr/bin/env bash
# wp-env activates plugins side by side, and one can undo another's.
set -euo pipefail

wp plugin activate --all --exclude=hello >&2
wp eval-file tests/e2e/seed.php "$1"
