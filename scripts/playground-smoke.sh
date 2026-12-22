#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/result"
unzip -q "$(python3 "$root/scripts/build.py")" -d "$tmp"
python3 - "$root/tests/smoke.php" "$tmp/blueprint.json" <<'PY'
import sys,json
activation = "<?php require '/wordpress/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/plugin.php'; wp_set_current_user(1); $r=activate_plugin('itech-content-publisher/itech-content-publisher.php'); if(is_wp_error($r)) throw new Exception($r->get_error_message());"
json.dump({"steps":[{"step":"runPHP","code":activation},{"step":"runPHP","code":open(sys.argv[1]).read()}]},open(sys.argv[2],"w"))
PY
"${WP_PLAYGROUND_CLI:-wp-playground-cli}" run-blueprint --wp "$1" --php "$2" \
  --mount-dir "$tmp/itech-content-publisher" /wordpress/wp-content/plugins/itech-content-publisher \
  --mount-dir "$tmp/result" /testresults --blueprint "$tmp/blueprint.json"
test "$(cat "$tmp/result/success.txt")" = PASS
