#!/usr/bin/env bash
# Runs every tests/*_test.php with XAMPP's PHP 8.0. Run from anywhere: bash tests/run.sh
cd "$(dirname "$0")/.."
PHP=/c/xampp/php/php.exe
for f in tests/*_test.php; do echo "== $f"; $PHP "$f" || exit 1; done
