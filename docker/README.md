# Déploiement Docker (développement local)

Cette configuration exécute le site UPTEP en conteneurs en reproduisant
fidèlement le layout attendu par le code (`/home/uptep/public_html` et
`/home/uptep/private`), donc **sans modifier l'application** pour Docker.

## Services

| Service | Rôle | Image |
| --- | --- | --- |
| `traefik` | Edge frontal : termine le TLS, redirige HTTP→HTTPS, Let's Encrypt en production | `traefik:v2.11` |
| `web` | Nginx interne : FastCGI PHP (liste blanche), rate limiting API bot, tailles de corps | `nginx:1.27-alpine` |
| `php` | PHP 8.4 FPM avec `pdo_pgsql` et `mbstring` | construite (`Dockerfile`) |
| `db` | PostgreSQL 17, bases `uptep` et `fzzz` initialisées depuis `database/` | construite (`db.Dockerfile`) |

Traefik ne parlant pas FastCGI, Nginx reste nécessaire derrière lui pour servir
le PHP ; Traefik ne fait que le routage et le TLS (`client → Traefik → Nginx → PHP-FPM`).

## Première utilisation

```sh
cd docker
./setup.sh                 # génère .env, config.json, bot-api.json, bot.env (non versionnés)
docker compose up -d --build
```

Créer le compte administrateur initial (le fichier de premier accès est
écrit dans le conteneur, à récupérer puis supprimer) :

```sh
docker compose exec php php /home/uptep/private/bin/account.php create admin admin /home/uptep/private/first-access.json
docker compose cp php:/home/uptep/private/first-access.json ./first-access.json
docker compose exec php rm /home/uptep/private/first-access.json
chmod 600 first-access.json
```

Ouvrir ensuite **https://localhost:8443** (certificat auto-signé Traefik par
défaut : `curl -k` ou « ignorer l'avertissement » dans le navigateur). Le HTTP
(8080) redirige vers HTTPS, car les cookies de session `__Host-` exigent Secure.

## Points reproduits de la production

- `/api/bot/v1/*` servi par `bot-api.php` en conservant `REQUEST_URI` et
  l'en-tête `Authorization` (`docker/nginx/bot-api-fastcgi.conf`).
- Rate limiting API : 30 requêtes/minute par IP, rafale 10
  (`limit_req_zone` dans `docker/nginx/nginx.conf`).
- `client_max_body_size 2m` sur `/api/bot/v1/terrain/`, 16k ailleurs.
- Seuls les scripts PHP listés explicitement sont exécutables ; tout autre
  `*.php` renvoie 404.
- Base `fzzz` en lecture seule côté application (`SET default_transaction_read_only`).
- Sessions PHP dans un volume dédié (`/home/uptep/private/sessions`).

## Variables d'environnement

- `UPTEP_DB_HOST` / `UPTEP_DB_PORT` : hôte PostgreSQL (défaut `127.0.0.1:5432`,
  surchargé par Compose avec `db:5432`). Voir `app/bootstrap.php`.
- `POSTGRES_PASSWORD` (`docker/.env`) : mot de passe du rôle `uptep` et du
  superuser `postgres` en local.
- `UPTEP_UID` / `UPTEP_GID` (défaut `1000:1000`) : identité du conteneur `php`,
  pour lire les fichiers privés montés en mode 600 (`config.json`,
  `bot-api.json`). Renseigner `id -u` / `id -g` de l'hôte si différents.
- `UPTEP_DOMAIN` : nom d'hôte servi par l'edge Traefik (`localhost` en local).
- `UPTEP_EMAIL` : contact du certificat Let's Encrypt.
- `UPTEP_CERT_RESOLVER` : vide en local (certificat auto-signé Traefik) ;
  `letsencrypt` en production (voir ci-dessous).
- Si les ports 8080/8443 sont occupés sur la machine, créer un
  `docker-compose.override.yml` local (non versionné) pour remapper les ports
  du service `traefik`.

## Initialisation de la base

`docker/init-db/05-uptep-migrations.sh` applique après le schéma de base les
migrations de `app/` et `database/` qui n'y sont pas encore intégrées (toutes
idempotentes), avec le rôle propriétaire `uptep` : la base de développement
correspond ainsi au code réellement déployé.

## Fixtures de test (données fictives)

`fixtures.sql` (base `uptep`) et `fixtures-fzzz.sql` (base `fzzz`) peuplent la
base de dev avec des données fictives : comptes (`chef1`, `membre1`, `membre2`,
mot de passe « Fixture-2026-dev! »), joueurs fzzz avec TDC variés, floods
en et hors fourchette TDC, chasses déclarées, demandes et convois.
À appliquer sur une base de dev uniquement, jamais en production :

```sh
docker compose cp fixtures.sql db:/fixtures.sql
docker compose cp fixtures-fzzz.sql db:/fixtures-fzzz.sql
docker compose exec -T db psql -U postgres -d uptep -f /fixtures.sql
docker compose exec -T db psql -U postgres -d fzzz -f /fixtures-fzzz.sql
```

## Base fzzz en développement

L'initialisation crée le schéma `fzzz` vide (`database/fzzz/schema.sql`).
Les données réelles du jeu ne sont pas dans le dépôt : pour un environnement
réaliste, restaurez une sauvegarde compatible :

```sh
docker compose exec -T db pg_restore -U postgres -d fzzz /chemin/dump.dump
# ou
cat dump.sql | docker compose exec -T db psql -U postgres -d fzzz
```

## Certificat Let's Encrypt

En local, Traefik sert son **certificat auto-signé par défaut** (pas de
configuration nécessaire). En production, Traefik obtient et renouvelle le
certificat Let's Encrypt automatiquement (challenge HTTP-01 sur le port 80,
résolveur `letsencrypt` déclaré dans `docker-compose.yml`, stockage dans le
volume `letsencrypt`) :

```sh
# Dans docker/.env :
#   UPTEP_DOMAIN=uptep.top
#   UPTEP_EMAIL=admin@example.tld
#   UPTEP_CERT_RESOLVER=letsencrypt
docker compose up -d --build
```

Le routeur HTTPS du service `web` reçoit alors
`traefik.http.routers.uptep.tls.certresolver=letsencrypt` via `UPTEP_CERT_RESOLVER`.

## Limites

- Certificat auto-signé par défaut en local : ne pas utiliser tel quel en
  production (voir « Certificat Let's Encrypt » ci-dessus).
- Le bot Discord (`uptep-discord-bot`) reste déployé hors de cette stack ;
  pointez son `UPTEP_API_URL` vers `https://<hôte>:8443/api/bot/v1` et son
  `UPTEP_API_TOKEN` vers la valeur `UPTEP_BOT_TOKEN` de `docker/.env`.
- Les montages bind de `public/`, `app/`, `bin/` rendent le code rechargeable
  à chaud en développement.
