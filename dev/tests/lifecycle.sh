#!/bin/sh
# Only run in the disposable shop created by dev/ci.sh.
set -eu
[ "$CPPS_MODE" = demo ] && [ "$PS_DOMAIN" = 127.0.0.1:8197 ] && [ "$DB_NAME" = prestashop_ci ] || exit 1
php -r '
require "config/config.inc.php";
if (_DB_SERVER_ !== "db" || _DB_NAME_ !== "prestashop_ci" || !Module::isInstalled("cloudprint")) {
    throw new RuntimeException("Expected the disposable CI installation");
}
'
php bin/console --env=prod prestashop:module uninstall cloudprint
php -r '
require "config/config.inc.php";
if (Module::isInstalled("cloudprint")) {
    throw new RuntimeException("CloudPrint is still installed");
}
$tables = array_map("current", Db::getInstance()->executeS("SHOW TABLES", true, false));
foreach (["config", "preview", "job"] as $name) {
    if (in_array(_DB_PREFIX_ . "cloudprint_" . $name, $tables, true)) {
        throw new RuntimeException("Module table left behind: " . $name);
    }
}
'
php bin/console --env=prod prestashop:module install cloudprint
