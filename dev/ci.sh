#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
sh dev/check.sh
sh dev/download-shop.sh .local/ci-shop
root=$PWD
export CPPS_MODE=demo PS_DOMAIN=shop.test DB_NAME=prestashop_ci
for domain in external.test:80 shop.test shop.test@external.test:80; do
  if PS_DOMAIN="$domain" DB_NAME=prestashop php dev/check-shop.php; then
    echo "Expected the shop guard to reject $domain" >&2
    exit 1
  fi
done
export ADMIN_PASSWD="$(php -r 'echo bin2hex(random_bytes(16));')"
export COVERAGE_FILE="$root/dist/coverage.xml"
cd .local/ci-shop
sh "$root/dev/install-shop.sh"
sh "$root/dev/install-module.sh" "$root/dist/cloudprint.zip"
sh "$root/dev/tests/lifecycle.sh"
php "$root/dev/fixtures.php"
php -d pcov.enabled=1 -d pcov.directory="$PWD/modules/cloudprint" "$root/dev/tests/run.php"
test -s "$COVERAGE_FILE"
cd "$root"
python3 dev/package.py --check
sha256sum -c dist/SHA256SUMS
