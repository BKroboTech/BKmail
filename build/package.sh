#!/usr/bin/env bash
# Builds the installation ZIP (SPEC §12): the committed files without development
# files, plus vendor/ with production dependencies. Needs git, composer and zip.
#   bash build/package.sh            -> build/out/bkmail-<VERSION>.zip and .sha256
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
version="$(tr -d '[:space:]' < VERSION)"
out="$root/build/out"
stage="$out/bkmail"
zipfile="bkmail-$version.zip"

rm -rf "$out"
mkdir -p "$stage"
git archive --format=tar HEAD | tar -x -C "$stage"
composer install --working-dir="$stage" --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist

test -f "$stage/vendor/autoload.php"
test -f "$stage/vendor/.htaccess"
for forbidden in tests .git .github config/config.php .env local build; do
  if [ -e "$stage/$forbidden" ]; then echo "must not be packaged: $forbidden" >&2; exit 1; fi
done

# Files sit at the root of the ZIP, so it unpacks straight into the site folder.
(cd "$stage" && zip -qr -X "$out/$zipfile" .)
(cd "$out" && sha256sum "$zipfile" > "$zipfile.sha256")
echo "$out/$zipfile"
