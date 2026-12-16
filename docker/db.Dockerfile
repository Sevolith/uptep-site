FROM postgres:17-bookworm

# Les extensions pg_trgm et unaccent utilisées par le schéma fzzz sont
# fournies par les modules contrib inclus dans l'image officielle.
COPY docker/init-db/ /docker-entrypoint-initdb.d/
COPY database/uptep/schema.sql /schema/uptep.sql
COPY database/fzzz/schema.sql /schema/fzzz.sql
# Migrations applicatives non encore intégrées au schéma de base.
COPY app/ /migrations/app/
# Tables de relevés de combats (base uptep), hors schéma de base.
COPY database/combat-reports.sql /migrations/combat-reports.sql
COPY database/combat-single-player.sql /migrations/combat-single-player.sql
COPY database/combat-tdp.sql /migrations/combat-tdp.sql

# Les dumps contiennent les méta-commandes \restrict/\unrestrict (psql récent) :
# on les retire pour rester compatibles avec toute version de psql 17.
RUN sed -i '/^\\restrict /d;/^\\unrestrict /d' /schema/uptep.sql /schema/fzzz.sql
