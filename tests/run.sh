#!/bin/sh
# Runs the audit on each fixture with --json and compares it with tests/expected/<name>.json.
# The "php" block depends on the PHP running the test, so it is checked for shape, then dropped.
# Usage, from the repo root: tests/run.sh   (UPDATE=1 tests/run.sh rewrites the expected files)
set -u
cd "$(dirname "$0")/.."
fail=0
for dir in tests/fixtures/*/; do
  name=$(basename "$dir")
  got=$(php qd-php-audit.php "tests/fixtures/$name" --json | php -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    $p = $d["php"];
    if (!preg_match("/^\d+\.\d+/", $p["version"]) || !is_array($p["extensions"])) { fwrite(STDERR, "bad php block\n"); exit(1); }
    unset($d["php"]);
    echo json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";') || { echo "FAIL $name (run)"; fail=1; continue; }
  if [ "${UPDATE:-}" = 1 ]; then printf '%s\n' "$got" > "tests/expected/$name.json"; fi
  if printf '%s\n' "$got" | diff -u "tests/expected/$name.json" - >/dev/null; then echo "ok   $name"
  else echo "FAIL $name"; printf '%s\n' "$got" | diff -u "tests/expected/$name.json" -; fail=1; fi
done
# Text mode runs and names the PHP version.
php qd-php-audit.php tests/fixtures/empty | grep -q "^PHP [0-9]" || { echo "FAIL text output"; fail=1; }
exit $fail
