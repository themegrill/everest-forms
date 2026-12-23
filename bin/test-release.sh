#!/bin/bash
# Simulates the WordPress.org deploy locally: the 10up action rsyncs the
# committed tree through .distignore. Builds ./build-test/everest-forms and a zip.
# Usage: bin/test-release.sh [git-ref]   (default HEAD)
set -e
REF="${1:-HEAD}"; ROOT="$(git rev-parse --show-toplevel)"; cd "$ROOT"
OUT="$ROOT/build-test"; rm -rf "$OUT"; mkdir -p "$OUT/src" "$OUT/everest-forms"
git archive "$REF" | tar -x -C "$OUT/src"
rsync -rc --exclude-from="$ROOT/.distignore" "$OUT/src/" "$OUT/everest-forms/"
rm -rf "$OUT/src"
(cd "$OUT" && zip -qr everest-forms-test.zip everest-forms)
echo "Files: $(find "$OUT/everest-forms" -type f | wc -l)  Zip: $(du -h "$OUT/everest-forms-test.zip" | cut -f1)"
echo "Must-have checks:"
for f in everest-forms.php readme.txt uninstall.php assets/css/bourbon/_bourbon.scss vendor/autoload.php dist/blocks.min.js dist/blocks.min.js.LICENSE.txt dist/form-selector/block.json; do
  [ -e "$OUT/everest-forms/$f" ] && echo "  ok      $f" || { echo "  MISSING $f"; MISS=1; }
done
for f in src docs bin; do [ -e "$OUT/everest-forms/$f" ] && { echo "  SHOULD NOT SHIP: $f"; MISS=1; }; done
php -l "$OUT/everest-forms/everest-forms.php" >/dev/null && echo "  php lint ok"
echo "Install with: wp plugin install $OUT/everest-forms-test.zip --force --activate"
exit ${MISS:-0}
