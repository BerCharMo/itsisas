#!/bin/sh
set -e

# Coolify (and most PaaS) clone the repository as root, while Apache runs as
# hostuser - uid 1000 - so that on a bind mount the files stay owned by the
# user who checks them out. Give that user the two places the app writes to:
# the app root (the setup wizard writes config.php there) and uploads/.
# On a local checkout these are already 1000:1000, so nothing changes.
if [ "$(id -u)" = "0" ]; then
    if [ "$(stat -c %u /var/www/html 2>/dev/null)" != "1000" ]; then
        chown 1000:1000 /var/www/html 2>/dev/null || true
    fi
    if [ "$(stat -c %u /var/www/html/uploads 2>/dev/null)" != "1000" ]; then
        chown -R 1000:1000 /var/www/html/uploads 2>/dev/null || true
    fi
    if [ -f /var/www/html/config.php ] && [ "$(stat -c %u /var/www/html/config.php 2>/dev/null)" != "1000" ]; then
        chown 1000:1000 /var/www/html/config.php 2>/dev/null || true
    fi
fi

# web and cron start at the same time and both patch the same files, so take
# a lock; the second one finds the hooks already there and does nothing.
if [ "${ITFLOW_I18N:-}" = "es" ] && [ -f /opt/itflow-i18n/apply_patches.php ]; then
    flock -w 60 /tmp/itflow-i18n.patch.lock php /opt/itflow-i18n/apply_patches.php || true
fi

exec docker-php-entrypoint "$@"
