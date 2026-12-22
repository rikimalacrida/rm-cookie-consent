#!/usr/bin/env bash
# Local test environment without Docker: MariaDB + PHP built-in server + WP-CLI.
# Usage: bin/test-env.sh up|down|reset|wp <args>
# WordPress core lives in $WP_ENV_DIR/wordpress (default /home/user/wp-env).
set -euo pipefail
WP_ENV_DIR=${WP_ENV_DIR:-/home/user/wp-env}
CORE="$WP_ENV_DIR/wordpress"
PORT=${WP_PORT:-8889}
PLUGIN_DIR=$(cd "$(dirname "$0")/.." && pwd)
SLUG=$(basename "$PLUGIN_DIR")
WP="php $WP_ENV_DIR/wp-cli.phar --allow-root --path=$CORE"

db_up() {
  if ! mysqladmin -uroot ping >/dev/null 2>&1; then
    (mysqld_safe --user=mysql >"$WP_ENV_DIR/mysqld.log" 2>&1 &)
    for _ in $(seq 1 30); do mysqladmin -uroot ping >/dev/null 2>&1 && break; sleep 1; done
  fi
}
web_up() {
  if ! curl -s -o /dev/null "http://localhost:$PORT/"; then
    (cd "$WP_ENV_DIR" && nohup php -S "localhost:$PORT" -t wordpress router.php >"$WP_ENV_DIR/server-$PORT.log" 2>&1 &)
    sleep 1
  fi
}
case "${1:-}" in
  up)
    db_up
    ln -sfn "$PLUGIN_DIR" "$CORE/wp-content/plugins/$SLUG"
    web_up
    $WP plugin activate "$SLUG" --quiet
    echo "WordPress: http://localhost:$PORT (admin/password)"
    ;;
  down)
    pkill -f "php -S localhost:$PORT" || true
    ;;
  reset)
    $WP db reset --yes --quiet
    $WP core install --url="http://localhost:$PORT" --title="RM Test" --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email --quiet
    $WP option update permalink_structure '/%postname%/' --quiet
    $WP plugin activate "$SLUG" --quiet
    ;;
  wp)
    shift; $WP "$@"
    ;;
  *) echo "usage: $0 up|down|reset|wp <args>" >&2; exit 2;;
esac
