#!/bin/sh
set -eu
php "$(dirname "$0")/check-shop.php"
admin=${PS_FOLDER_ADMIN:-admin-test}
case "$admin" in admin*) ;; *) exit 1 ;; esac
case "$admin" in *[!a-zA-Z0-9_-]*) exit 1 ;; esac
php -r '
for ($i = 0; $i < 60; ++$i) {
    try {
        $db = new PDO("mysql:host=db;dbname=" . getenv("DB_NAME"), "root", getenv("DB_PASSWD"));
        if ($db->query("SHOW TABLES")->fetch()) {
            throw new RuntimeException("Use an empty demo database");
        }
        exit(0);
    } catch (PDOException $e) {
        sleep(2);
    }
}
throw new RuntimeException("MySQL not ready");
'
php install/index_cli.php --domain="$PS_DOMAIN" --db_server=db --db_name="$DB_NAME" \
  --db_user=root --db_password="$DB_PASSWD" --password="$ADMIN_PASSWD" \
  --email="${ADMIN_MAIL:-admin@shop.test}" --name=CloudPrint --language=en --country=us --newsletter=0 --send_email=0
for candidate in admin*; do
  if [ -d "$candidate/themes/new-theme" ] && [ -f "$candidate/index.php" ]; then
    mv "$candidate" "$admin"
    break
  fi
done
test -f "$admin/index.php"
