#!/bin/sh
# Prepares a Linux server: creates .env.production with random passwords and the backup folder.
# Existing files are never changed.
#
#   sudo sh docker/setup-production.sh inventory.example.lk [public|internal|files] [backup folder]
set -eu
cd "$(dirname "$0")/.."
domain=${1:?Usage: sudo sh docker/setup-production.sh domain [public|internal|files] [backup folder]}
tls=${2:-public}
backups=${3:-/var/backups/aaib}
secret=docker/secrets/db_root_password_production.txt

password() { LC_ALL=C tr -dc 'A-HJ-NP-Za-km-z2-9' < /dev/urandom | head -c 32; }

umask 077
if [ -e .env.production ]; then
    echo ".env.production exists already. It was not changed."
else
    sed -e "s|^SITE_ADDRESS=.*|SITE_ADDRESS=$domain|" -e "s|^APP_URL=.*|APP_URL=https://$domain/|" \
        -e "s|^TLS_MODE=.*|TLS_MODE=$tls|" -e "s|^BACKUP_DIR=.*|BACKUP_DIR=$backups|" \
        -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(password)|" .env.production.example > .env.production
    echo ".env.production was created."
fi
mkdir -p docker/secrets
if [ -e "$secret" ]; then
    echo "The MySQL administrator password exists already. It was not changed."
else
    password > "$secret"
    echo "The MySQL administrator password was created in docker/secrets."
fi
# The application runs as user 33 (www-data) and must be able to write its backups there.
mkdir -p "$backups"
chown 33:33 "$backups"
chmod 750 "$backups"
echo "Next: docker compose --env-file .env.production -f docker-compose.production.yml up -d --build"
