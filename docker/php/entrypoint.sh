#!/bin/sh
set -e
mkdir -p /home/uptep/private/sessions
# En exécution non-root (user: UID:GID dans compose), le volume sessions est
# déjà préparé par le Dockerfile avec le bon propriétaire.
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data /home/uptep/private/sessions
fi
exec docker-php-entrypoint "$@"
