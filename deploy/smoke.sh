#!/bin/sh
# Жив ли сайт: ./deploy/smoke.sh https://goo.example.com
set -eu
site=${1:?адрес сайта}
cd "$(dirname "$0")"

say() { echo "  ок    $1"; }
fail() { echo "  ПЛОХО $1" >&2; exit 1; }

page=$(curl -fsS "$site/") || fail 'страница игры не открывается'
echo "$page" | grep -q 'id="app"' || fail 'по адресу сайта лежит не игра'
say 'игра открывается'

js=$(echo "$page" | grep -o 'assets/[^"]*\.js' | head -1)
curl -fsS "$site/$js" -o /tmp/wob-game.js || fail 'не отдаётся код игры'
grep -q 'Войти как разработчик' /tmp/wob-game.js && fail 'в сборку попал вход разработчика'
say 'код игры на месте, входа разработчика в нём нет'

curl -fsS "$site/up" >/dev/null || fail 'сервер не отвечает'
curl -fsS "$site/api/catalog" | grep -q '"canon"' || fail 'каталог не отвечает'
say 'сервер и база отвечают'

code=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$site/api/auth/dev" -H 'Content-Type: application/json' -d '{"email":"a@b.c"}')
[ "$code" = 404 ] || fail "вход разработчика ответил $code, а должен 404"
say 'вход разработчика закрыт'

for f in .env composer.json artisan; do
  curl -s "$site/$f" | grep -qE 'APP_KEY|laravel|artisan' && fail "наружу виден $f"
done
say 'внутренние файлы не видны'

docker compose exec -T app php -r '
  $r = json_decode(file_get_contents("http://verifier:8090/verify", false, stream_context_create(["http" => [
    "method" => "POST", "header" => "Content-Type: application/json", "content" => json_encode([
      "level" => ["id" => "x", "width" => 100, "height" => 100, "goal" => 0, "gravity" => ["x" => 0, "y" => 0], "entities" => []],
      "seed" => 1, "input" => [], "ticks" => 60, "rulesVersion" => 7]) ]])), true);
  exit(isset($r["ok"]) ? 0 : 1);' || fail 'служба проверки рекордов не отвечает'
docker compose exec -T app php artisan wob:verify-runs >/dev/null || fail 'проверка рекордов не запускается'
say 'проверка рекордов работает'
