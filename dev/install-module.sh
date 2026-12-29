#!/bin/sh
set -eu
php "$(dirname "$0")/check-shop.php"
archive=${1:-$CPPS_MODULE_ARCHIVE}
installed=$(php -r '
require "config/config.inc.php";
if (_DB_SERVER_ !== "db" || _DB_NAME_ !== getenv("DB_NAME")) {
    throw new RuntimeException("Unexpected demo database");
}
$zip = new ZipArchive();
if (true !== $zip->open($argv[1]) || !$zip->extractTo("modules")) {
    throw new RuntimeException("Cannot extract CloudPrint archive");
}
// PrestaShop compares config.xml against the entry point mtime. The reproducible ZIP uses a fixed date.
if (!touch("modules/cloudprint/cloudprint.php")) {
    throw new RuntimeException("Cannot refresh the module entry point");
}
echo (int) Module::isInstalled("cloudprint");
' "$archive")
case "$installed" in
  0) php bin/console --env=prod prestashop:module install cloudprint ;;
  1) exit 0 ;;
  *) echo "Could not determine CloudPrint installation status" >&2; exit 1 ;;
esac
