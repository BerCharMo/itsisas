#!/bin/sh
set -e

# web and cron start at the same time and both patch the same files, so take
# a lock; the second one finds the hooks already there and does nothing.
if [ "${ITFLOW_I18N:-}" = "es" ] && [ -f /opt/itflow-i18n/apply_patches.php ]; then
    flock -w 60 /tmp/itflow-i18n.patch.lock php /opt/itflow-i18n/apply_patches.php || true
fi

exec docker-php-entrypoint "$@"
