#!/bin/sh
set -e

DATA_DIR="${MYVYU_DATA_DIR:-/var/www/data}"
mkdir -p "$DATA_DIR"
chown -R nobody:nobody "$DATA_DIR"
chmod 750 "$DATA_DIR"

# Harden PHP runtime defaults (hide version header + lock down session cookies)
PHP_CONF_DIR="/etc/php85/conf.d"
if [ -d "$PHP_CONF_DIR" ]; then
  cat <<'EOF' > "$PHP_CONF_DIR/99-myvyu-security.ini"
expose_php = Off
session.cookie_httponly = 1
session.use_strict_mode = 1
session.use_only_cookies = 1
session.cookie_samesite = Lax
EOF
fi

# Expose selected environment variables to PHP-FPM workers
PHP_FPM_ENV_CONF="/etc/php85/php-fpm.d/zz-myvyu-env.conf"
if [ -d "/etc/php85/php-fpm.d" ]; then
  {
    echo "[www]"
    echo "clear_env = no"
  } > "$PHP_FPM_ENV_CONF"
fi

exec "$@"
