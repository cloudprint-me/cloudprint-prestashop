#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
find cloudprint dev -name '*.php' ! -name test-connector.php ! -name demo-cloudprint.php -type f -print0 | xargs -0 php -l
python3 dev/package.py
python3 dev/package.py --check
sha256sum dist/cloudprint.zip > dist/SHA256SUMS
