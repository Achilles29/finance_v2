#!/bin/sh
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
PHP_BIN=${FINANCE_PHP_BIN:-/www/server/php/81/bin/php}
cd "$ROOT"
exec flock -n /var/lib/finance-secrets/telegram/worker.lock "$PHP_BIN" index.php telegram run_due
