#!/bin/sh
set -e

# Storage and cache directories must exist inside the bind-mounted tree as well,
# otherwise a fresh clone cannot write sessions, views or logs.
mkdir -p \
    storage/app/public/products \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Uploads are data, never code: no PHP-bearing file may live under the public uploads
# path, and nothing there is executable. nginx additionally refuses to pass anything
# under /storage/ to PHP-FPM (docker/nginx/default.conf).
find storage/app/public -type f \
    \( -name '*.php' -o -name '*.phtml' -o -name '*.phar' -o -name '*.php[0-9]' \) \
    -delete 2>/dev/null || true
chmod -R a-x+X storage/app/public 2>/dev/null || true

# The image runs as www-data (see Dockerfile). A bind mount from Windows presents
# permissive permissions, so no chown is required; if a Linux host is used, run the
# ownership fix script once (scripts/fix-permissions.sh).
exec "$@"
