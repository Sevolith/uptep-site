# Déploiement Docker (développement local)

Cette configuration exécute le site UPTEP en conteneurs en reproduisant
fidèlement le layout attendu par le code (`/home/uptep/public_html` et
`/home/uptep/private`), donc **sans modifier l'application** pour Docker.

## Services

| Service | Rôle | Image |
| --- | --- | --- |
| `db` | PostgreSQL 17, bases `uptep` et `fzzz` initialisées depuis `database/` | construite (`db.Dockerfile`) |
| `php` | PHP 8.4 FPM avec `pdo_pgsql` et `mbstring` | construite (`Dockerfile`) |
| `web` | Nginx : TLS auto-signé, rate limiting API bot, liste blanche PHP | `nginx:1.27-alpine` |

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

Ouvrir ensuite **https://localhost:8443** (certificat auto-signé : `curl -k`
 ou « ignorer l'avertissement » dans le navigateur). Le HTTP (8080) redirige
vers HTTPS, car les cookies de session `__Host-` exigent Secure.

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

## Base fzzz en développement

L'initialisation crée le schéma `fzzz` vide (`database/fzzz/schema.sql`).
Les données réelles du jeu ne sont pas dans le dépôt : pour un environnement
réaliste, restaurez une sauvegarde compatible :

```sh
docker compose exec -T db pg_restore -U postgres -d fzzz /chemin/dump.dump
# ou
cat dump.sql | docker compose exec -T db psql -U postgres -d fzzz
```

## Limites

- Certificat auto-signé : ne pas utiliser tel quel en production (terminer TLS
  derrière un vrai reverse proxy ou un certificat Let's Encrypt).
- Le bot Discord (`uptep-discord-bot`) reste déployé hors de cette stack ;
  pointez son `UPTEP_API_URL` vers `https://<hôte>:8443/api/bot/v1` et son
  `UPTEP_API_TOKEN` vers la valeur `UPTEP_BOT_TOKEN` de `docker/.env`.
- Les montages bind de `public/`, `app/`, `bin/` rendent le code rechargeable
  à chaud en développement.
