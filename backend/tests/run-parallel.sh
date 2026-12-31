#!/usr/bin/env bash
# Runs the test classes side by side, each in its own database.
# The results are also saved as build/junit/*.xml, from which docs/TEST_REPORT.md is made.
# Usage: tests/run-parallel.sh   (needs a MySQL user that may create the databases aaib_test_*)
cd "$(dirname "$0")/.." || exit 1
mkdir -p build/junit; rm -f build/junit/*.xml
out=$(mktemp -d); pids=(); names=()
for f in tests/feature/*Test.php; do
    n=$(basename "$f" .php)
    AAIB_TEST_DB="aaib_test_${n,,}" php vendor/phpunit/phpunit/phpunit --no-logging --log-junit "build/junit/$n.xml" --cache-directory "build/.cache-$n" "$f" > "$out/$n" 2>&1 &
    pids+=($!); names+=("$n")
done
fail=0
for i in "${!pids[@]}"; do
    wait "${pids[$i]}" && s=ok || { s=FAILED; fail=1; }
    echo "== ${names[$i]}: $s"; tail -n +6 "$out/${names[$i]}" | grep -v '^$' | tail -n "${LINES_SHOWN:-60}"
done
rm -r "$out"; exit $fail
