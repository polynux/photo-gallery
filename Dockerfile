# PHP 8.5.12: first build carrying the 2026-10-21 PHP core RCE fixes
# (CVE-2026-109618 / CVE-2026-109619). Pinned by digest: upstream only
# rebuilds its current release line, so the old 1.12.7 tag stayed on 8.5.11.
FROM dunglas/frankenphp:1.13.2-php8.5@sha256:8a7a935deb33959200628497b8201423c8b777d513a62ac1b69a91c624afdb3d AS base

ENV SERVER_NAME=:80
ENV CI=true

ARG UID=1000
ARG GID=1000
ENV USER=appuser

COPY "./php.ini-production" "/usr/local/etc/php/php.ini"

RUN install-php-extensions \
    pdo_mysql \
    gd \
    intl \
    zip \
    opcache

RUN apt update && apt install -y --no-install-recommends \
    sqlite3 \
    borgbackup \
    && rm -rf /var/lib/apt/lists/*

RUN \
    useradd ${USER}; \
    usermod -u ${UID} ${USER}; \
    groupmod -g ${GID} ${USER}; \
    setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
    mkdir -p /backup /config/caddy /data/caddy && \
    chown -R ${UID}:${GID} /config /backup /data

COPY docker/backup.sh /usr/local/bin/backup
RUN chmod +x /usr/local/bin/backup

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

FROM base AS dev

WORKDIR /app

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

COPY . .

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --no-dev

# Generate optimized autoloader and run other composer scripts
RUN composer dump-autoload --optimize --no-dev \
    && composer run-script post-autoload-dump --no-dev

# Build frontend assets
FROM node:24-slim AS frontend
ENV PNPM_HOME="/pnpm"
ENV PATH="$PNPM_HOME:$PATH"
RUN corepack enable
COPY . /app
RUN rm -rf /app/node_modules /app/public/build
# The Tailwind build reads CSS/views from vendor (excluded from the build
# context), so copy the composer vendor tree from the dev stage.
COPY --from=dev /app/vendor /app/vendor
WORKDIR /app

RUN --mount=type=cache,id=pnpm,target=/pnpm/store pnpm install
RUN pnpm run build

FROM dev AS prod
WORKDIR /app
COPY --from=frontend /app/public/build /app/public/build

# Set proper permissions
RUN chown -R ${UID}:${GID} /app \
    && chmod -R 755 /app/storage /app/bootstrap/cache

USER ${USER}

# Runtime caches are created by entrypoint.sh (needs runtime env).
# APP_KEY must be provided at runtime via environment (never baked in).
# Run `php artisan key:generate` once before first deploy and store the key.

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["frankenphp", "run", "-c", "/etc/caddy/Caddyfile"]