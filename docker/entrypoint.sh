#!/bin/sh
set -e

# Apply pending database migrations (and create the bootstrap admin) before serving traffic.
if [ "${SKIP_MIGRATIONS:-0}" != "1" ]; then
    php /var/www/html/lib/migrate.php
fi

# Look for a newer release once a day (lib/update_check.php); retry after an hour if that fails.
if [ "$1" = "apache2-foreground" ]; then
    (
        while true; do
            if php /var/www/html/lib/update_check.php; then sleep 86400; else sleep 3600; fi
        done
    ) &
fi

exec docker-php-entrypoint "$@"
