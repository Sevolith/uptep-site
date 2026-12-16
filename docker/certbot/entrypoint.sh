#!/bin/sh
# Émission initiale puis renouvellement Let's Encrypt (méthode webroot).
# Les certificats sont écrits dans le volume "letsencrypt", monté en lecture
# seule dans le conteneur web (/etc/letsencrypt).
set -e

ARGS="--webroot -w /var/www/certbot -d $UPTEP_DOMAIN --agree-tos --non-interactive --no-eff-email --keep-until-expiring"
if [ -n "$UPTEP_EMAIL" ]; then
    ARGS="$ARGS --email $UPTEP_EMAIL"
fi

certbot certonly $ARGS || echo "Émission initiale ignorée (certificat peut-être déjà présent)."

trap 'exit 0' TERM INT
while :; do
    certbot renew --webroot -w /var/www/certbot
    sleep 43200 &
    wait $!
done
