#!/bin/sh
set -eu

cd /www/wwwroot/finance
php_bin=${ROASTERY_PHP_BIN:-/www/server/php/81/bin/php}
exec /usr/bin/flock -n /var/lib/finance-secrets/runtime/roastery-reconcile.lock "$php_bin" index.php roastery_checkout reconcile
