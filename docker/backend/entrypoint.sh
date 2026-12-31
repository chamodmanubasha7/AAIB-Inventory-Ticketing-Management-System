#!/bin/sh
# Prepares the container, then starts the real command (Apache).
set -e
cd /var/www/html

for d in backups cache debugbar logs session uploads; do
    mkdir -p "writable/$d"
done

# "vendor" is a volume and survives a rebuild. Bring it up to date when composer.lock changed.
# The production image has its packages built in and no Composer.
if command -v composer > /dev/null && ! sha256sum --check --status vendor/.installed-lock 2>/dev/null; then
    echo "composer.lock has changed: installing PHP packages ..."
    composer install --no-interaction --no-progress
    sha256sum composer.lock > vendor/.installed-lock
fi

# Reminders, warnings and e-mails: ask every minute whether something is due. The application remembers
# what it has done, so a restart or a second run does no harm. AAIB_SCHEDULER=off in .env stops this.
if [ "${AAIB_SCHEDULER:-on}" = "on" ] && [ "$1" = "apache2-foreground" ]; then
    (
        while sleep 60; do
            php spark aaib:schedule --no-header > writable/logs/scheduler-last-run.log 2>&1 || true
        done
    ) &
fi

exec docker-php-entrypoint "$@"
