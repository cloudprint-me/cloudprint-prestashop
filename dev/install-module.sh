#!/bin/sh
set -eu
[ "$CPPS_MODE" = demo ] && [ "$PS_DOMAIN" = 127.0.0.1:8197 ] || exit 1
archive=${1:-/packages/cloudprint.zip}
installed=$(php -r '
$zip = new ZipArchive();
if (true !== $zip->open($argv[1]) || !$zip->extractTo("modules")) {
    throw new RuntimeException("Cannot extract CloudPrint archive");
}
// PrestaShop compares config.xml against the entry point mtime. The reproducible ZIP uses a fixed date.
if (!touch("modules/cloudprint/cloudprint.php")) {
    throw new RuntimeException("Cannot refresh the module entry point");
}
require "config/config.inc.php";
echo (int) Module::isInstalled("cloudprint");
' "$archive")
case "$installed" in
  0) php bin/console --env=prod prestashop:module install cloudprint ;;
  1) exit 0 ;;
  *) echo "Could not determine CloudPrint installation status" >&2; exit 1 ;;
esac
