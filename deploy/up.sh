#!/bin/sh
# Поднять игру или обновить её до свежей версии. Запускать можно сколько угодно.
#
#   DOMAIN=goo.example.com GOOGLE_CLIENT_ID=… OWNER_EMAILS=вы@gmail.com ./deploy/up.sh
#
# Домен и ключ спрашиваются один раз и остаются в deploy/.env вместе с паролями,
# которые придумываются здесь же.
set -eu
cd "$(dirname "$0")"

secret() { head -c 32 /dev/urandom | base64 | tr -d '\n'; }

if [ ! -f .env ]; then
  if [ -z "${DOMAIN:-}" ]; then
    printf 'Домен (например goo.example.com): '
    read -r DOMAIN
  fi
  [ -n "$DOMAIN" ] || { echo 'Без домена нельзя: на него выдаётся сертификат.' >&2; exit 1; }

  umask 077
  cat > .env <<EOF
DOMAIN=$DOMAIN
GOOGLE_CLIENT_ID=${GOOGLE_CLIENT_ID:-}
OWNER_EMAILS=${OWNER_EMAILS:-}
APP_KEY=base64:$(secret)
DB_PASSWORD=$(secret | tr -dc 'A-Za-z0-9')
EOF
  echo "Настройки записаны в deploy/.env — сохраните копию: без APP_KEY и пароля базы её не открыть."
fi

# Заведи папку сам Docker — она досталась бы root, и restore.sh не смог бы в неё
# писать.
mkdir -p backups

docker compose up -d --build --wait --wait-timeout 300

# Пустая витрина — плохая первая встреча, и гость встречается с ней первым.
# История ставится, только если нет ни одной.
if [ "$(docker compose exec -T db psql -U wob -Atc 'select count(*) from stories')" = 0 ]; then
  docker compose exec -T app php artisan wob:import deploy/first-story.json --user=author@wob.local --release --guests
fi

docker image prune -f >/dev/null
echo "Готово: https://$(sed -n 's/^DOMAIN=//p' .env)"
