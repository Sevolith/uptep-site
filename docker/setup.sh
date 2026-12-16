#!/bin/sh
# Génère les fichiers locaux requis par docker-compose (jamais versionnés) :
#   docker/.env, docker/config.json, docker/bot-api.json, docker/bot.env
set -e
cd "$(dirname "$0")"

if [ ! -f .env ]; then
    POSTGRES_PASSWORD=$(openssl rand -hex 16)
    UPTEP_BOT_TOKEN="uptep_bot_$(openssl rand -hex 32)"
    sed -e "s/^POSTGRES_PASSWORD=.*/POSTGRES_PASSWORD=$POSTGRES_PASSWORD/" \
        -e "s/^UPTEP_BOT_TOKEN=.*/UPTEP_BOT_TOKEN=$UPTEP_BOT_TOKEN/" \
        .env.example > .env
    chmod 600 .env
    echo ".env généré (POSTGRES_PASSWORD et UPTEP_BOT_TOKEN aléatoires)."
else
    echo ".env existe déjà, conservé."
fi

# shellcheck disable=SC2002
POSTGRES_PASSWORD=$(sed -n 's/^POSTGRES_PASSWORD=//p' .env | tail -1)
UPTEP_BOT_TOKEN=$(sed -n 's/^UPTEP_BOT_TOKEN=//p' .env | tail -1)
UPTEP_ADMIN_DISCORD_IDS=$(sed -n 's/^UPTEP_ADMIN_DISCORD_IDS=//p' .env | tail -1)
TOKEN_HASH=$(printf '%s' "$UPTEP_BOT_TOKEN" | openssl dgst -sha256 | awk '{print $NF}')

RATE_KEY=$(openssl rand -hex 32)

# dummy_hash : hash Argon2id factice pour l'égalisation de timing (voir config.example.json).
DUMMY_HASH=$(docker compose run --rm php php -r 'echo password_hash(bin2hex(random_bytes(16)), PASSWORD_ARGON2ID);' 2>/dev/null) \
    || DUMMY_HASH='$argon2id$v=19$m=65536,t=4,p=1$c29tZXZhbHVl$c29tZXZhbHVl'

cat > config.json <<JSON
{
  "db_user": "uptep",
  "db_password": "$POSTGRES_PASSWORD",
  "rate_key": "$RATE_KEY",
  "dummy_hash": "$DUMMY_HASH"
}
JSON

cat > bot-api.json <<JSON
{
  "enabled": true,
  "token_hash": "$TOKEN_HASH",
  "expires_at": null,
  "scopes": [
    "health:read",
    "membres:read",
    "demandes:read",
    "demandes:create",
    "demandes:validate",
    "demandes:cancel",
    "demandes:finish",
    "convois:read",
    "convois:create",
    "convois:cancel",
    "rapports:read",
    "demandes:adjust",
    "terrain:read",
    "terrain:write",
    "floods:read",
    "floods:write"
  ],
  "terrain_guild_id": "YOUR_DISCORD_GUILD_ID"
}
JSON

cat > bot.env <<ENV
UPTEP_API_TOKEN=$UPTEP_BOT_TOKEN
ADMIN_DISCORD_IDS=$UPTEP_ADMIN_DISCORD_IDS
ENV

chmod 600 config.json bot-api.json bot.env
echo "config.json, bot-api.json et bot.env générés (chmod 600)."
echo "Terminez par : docker compose up -d --build"
