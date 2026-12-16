FROM php:8.4-fpm-bookworm

# UID/GID de l'utilisateur hôte : le conteneur php tourne avec cet identité
# pour pouvoir lire les fichiers privés (config.json, bot-api.json, mode 600)
# montés depuis le dépôt. Par défaut 1000:1000 (premier utilisateur Linux).
ARG UPTEP_UID=1000
ARG UPTEP_GID=1000

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libonig-dev \
    && docker-php-ext-install pdo_pgsql mbstring \
    && rm -rf /var/lib/apt/lists/*

# Les variables d'environnement du conteneur doivent rester visibles par getenv() dans PHP-FPM.
RUN echo 'clear_env = no' > /usr/local/etc/php-fpm.d/zz-uptep.conf

# Reproduit le layout attendu par le code : /home/uptep/public_html et /home/uptep/private.
RUN mkdir -p /home/uptep/public_html /home/uptep/private/app /home/uptep/private/bin \
    /home/uptep/private/sessions /home/uptep/discord-bot \
    && chown -R ${UPTEP_UID}:${UPTEP_GID} /home/uptep/private

COPY public/ /home/uptep/public_html/
COPY app/ /home/uptep/private/app/
COPY bin/ /home/uptep/private/bin/

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-uptep.ini
COPY docker/php/entrypoint.sh /usr/local/bin/uptep-entrypoint.sh
RUN chmod +x /usr/local/bin/uptep-entrypoint.sh

WORKDIR /home/uptep

ENTRYPOINT ["uptep-entrypoint.sh"]
CMD ["php-fpm"]
