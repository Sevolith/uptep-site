#!/bin/sh
set -e
mkdir -p /home/uptep/private/sessions
chown -R www-data:www-data /home/uptep/private/sessions
exec docker-php-entrypoint "$@"
