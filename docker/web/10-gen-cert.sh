#!/bin/sh
# Génère un certificat auto-signé pour le développement local si absent.
set -e
mkdir -p /etc/nginx/certs
if [ ! -f /etc/nginx/certs/uptep.crt ]; then
    openssl req -x509 -newkey rsa:2048 -nodes \
        -keyout /etc/nginx/certs/uptep.key \
        -out /etc/nginx/certs/uptep.crt \
        -days 365 -subj "/CN=localhost" \
        -addext "subjectAltName=DNS:localhost,IP:127.0.0.1"
fi
