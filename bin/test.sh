#!/usr/bin/env bash
# Alle Unit-Tests; Exit 1, sobald einer fehlschlägt (Ausgabe des fehlgeschlagenen Tests wird gezeigt).
set -uo pipefail
cd "$(dirname "$0")/.."
rc=0
for t in tests/unit/test-*.php; do
	out=$(php "$t" 2>&1); r=$?
	if [ $r -ne 0 ]; then echo "FEHLER $t"; echo "$out" | grep -E "✘|Fatal|Warning|Notice|Deprecated" | head -20; rc=1
	else echo "$t: $(echo "$out" | tail -1)"; fi
done
exit $rc
