# syntax=docker/dockerfile:1

# Игра живёт в соседнем репозитории и приходит отдельным контекстом `game` —
# см. compose.yaml. Клонировать её рядом не нужно.

# --- игра -------------------------------------------------------------------
FROM node:22-alpine AS game-deps
WORKDIR /game
COPY --from=game package.json package-lock.json ./
# Браузер нужен только проверкам, здесь он — двести лишних мегабайт.
RUN PUPPETEER_SKIP_DOWNLOAD=1 npm ci --no-audit --no-fund

FROM game-deps AS game-build
COPY --from=game . .
# В репозитории игры лежит .env.local с включённым входом разработчика. Vite
# читает его и при сборке для людей, и кнопка попала бы на сайт.
RUN rm -f .env.local
ARG GOOGLE_CLIENT_ID=""
RUN VITE_GOOGLE_CLIENT_ID="$GOOGLE_CLIENT_ID" VITE_DEV_LOGIN= npm run build
# Первая история для пустого сайта — та, что лежит в игре. Импорту нужна шапка.
RUN node -e "const fs=require('fs'); const lib=JSON.parse(fs.readFileSync('src/levels/library.json','utf8')); fs.writeFileSync('/first-story.json', JSON.stringify({...lib, format:'goo-bundle', version:1, kind:'library'}))"

# --- проверка рекордов ------------------------------------------------------
# Из тех же исходников, что и игра: рекорд обязан проверяться той физикой, на
# которой он поставлен.
FROM node:22-alpine AS verifier
WORKDIR /game
ENV NODE_ENV=production VERIFIER_PORT=8090
COPY --from=game-deps /game/node_modules ./node_modules
COPY --from=game package.json ./
COPY --from=game src ./src
COPY --from=game tools ./tools
USER node
CMD ["node", "tools/verifier.mjs"]

# --- сервер -----------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.3 AS app
RUN install-php-extensions pdo_pgsql intl bcmath gd zip opcache pcntl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
 && mkdir -p bootstrap/cache storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-wob.ini
COPY deploy/Caddyfile /etc/caddy/Caddyfile
COPY --from=game-build /game/dist /game
COPY --from=game-build /first-story.json /app/deploy/first-story.json
CMD ["sh", "-c", "php artisan migrate --force && exec frankenphp run --config /etc/caddy/Caddyfile"]
