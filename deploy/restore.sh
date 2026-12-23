#!/bin/sh
# Вернуть базу из копии: ./deploy/restore.sh deploy/backups/wob-….sql.gz
#
# Нынешняя база стирается. Перед этим с неё снимается копия — рядом с остальными.
set -eu
file=$(cd "$(dirname "${1:?файл копии}")" && pwd)/$(basename "$1")
cd "$(dirname "$0")"
gzip -t "$file"

docker compose stop app scheduler
docker compose exec -T db pg_dump -U wob wob | gzip > "backups/before-restore-$(date +%F-%H%M%S).sql.gz"
docker compose exec -T db psql -q -U wob -d postgres -c 'drop database wob with (force)' -c 'create database wob'
gunzip -c "$file" | docker compose exec -T db psql -q -v ON_ERROR_STOP=1 -U wob wob >/dev/null
docker compose up -d --wait
echo 'База восстановлена.'
