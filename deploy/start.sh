#!/bin/sh
set -eu
: "${APP_KEY:?Missing application key}" "${DB_PASSWORD:?Missing DB password}"
: "${WORKER_DB_PASSWORD:?Missing worker password}" "${OVERDUE_TRIGGER_TOKEN:?Missing job token}"
if [ -n "${PROVISION_PASSWORD:-}" ]; then
    DB_USERNAME=root DB_PASSWORD="$PROVISION_PASSWORD" php artisan migrate --force
    php deploy/provision.php
    unset PROVISION_PASSWORD REVIEW_ADMIN_PASSWORD REVIEW_MEMBER_PASSWORD
fi
php artisan config:cache
php artisan route:cache
exec apache2-foreground
