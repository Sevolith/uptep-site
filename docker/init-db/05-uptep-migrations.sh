#!/bin/sh
# Applique, après le schéma de base, les migrations de app/ qui n'y sont pas
# encore intégrées (toutes idempotentes : ADD/CREATE IF NOT EXISTS), pour que
# la base de développement corresponde au code réellement déployé.
set -e
for f in \
    discord-login-terms \
    demand-visibility \
    demand-cover-lock \
    wanted-time \
    convoy-events \
    construction-launch \
    game-works \
    script-hunts \
    bot-hunts \
    script-floods \
    member-report \
    user-preferences
do
    # Exécuté avec le rôle propriétaire uptep (comme le schéma de base) pour
    # que les objets créés appartiennent au rôle applicatif.
    PGPASSWORD="$POSTGRES_PASSWORD" psql -v ON_ERROR_STOP=1 --username uptep --dbname uptep \
        --file="/migrations/app/$f.sql"
done

# Relevés de combats (hors schéma de base), même rôle propriétaire.
for f in combat-reports combat-single-player combat-tdp; do
    PGPASSWORD="$POSTGRES_PASSWORD" psql -v ON_ERROR_STOP=1 --username uptep --dbname uptep \
        --file="/migrations/$f.sql"
done
