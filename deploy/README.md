# Размещение

Игра, сервер, база и проверка рекордов на одной машине. Обновление и первый
запуск — одна и та же команда.

## Что нужно

- **Сервер** с Ubuntu или Debian, от 2 ГБ памяти, открытые порты 80 и 443.
- **Домен**, у которого запись A указывает на адрес сервера. Сертификат получится
  сам, но только когда домен уже ведёт сюда.
- **Ключ Google** для входа: [Google Cloud Console](https://console.cloud.google.com/apis/credentials)
  → OAuth client ID → Web application. В *Authorized JavaScript origins* —
  `https://ваш-домен`. Без ключа игра работает, но войти нельзя.

## Запуск без терминала

При создании сервера у большинства хостингов есть поле *User data* (*Cloud-init*).
Вставьте туда это, подставив своё, — сервер всё поставит сам минут за десять:

```sh
#!/bin/sh
set -eu
export HOME=/root
export DOMAIN=goo.example.com
export GOOGLE_CLIENT_ID=ваш-ключ.apps.googleusercontent.com
export OWNER_EMAILS=вы@gmail.com
apt-get update && apt-get install -y git curl
curl -fsSL https://get.docker.com | sh
git clone https://github.com/EugeneErg/wob-back /opt/wob
/opt/wob/deploy/up.sh
```

То же можно выполнить руками на готовом сервере. Ход установки по user data пишется
в `/var/log/cloud-init-output.log`.

`OWNER_EMAILS` — почта вашего аккаунта Google; несколько пишутся через запятую. Под
каждой выпущенной историей у вас появится кнопка «Показать гостям»: такую историю
играют целиком и без входа.

## Дальше

```sh
cd /opt/wob
git pull && ./deploy/up.sh                    # обновить сервер и игру
./deploy/smoke.sh https://ваш-домен           # всё ли живо
docker compose -f deploy/compose.yaml logs -f app   # что происходит
./deploy/restore.sh deploy/backups/wob-….sql.gz     # вернуть базу из копии
```

Если запуск сорвался с `address already in use` или на скачивании, повторите
`up.sh`: он продолжит с того же места.

Сменить домен, ключ Google или владельца — поправить `deploy/.env` и снова `up.sh`.

## Что беречь

- `deploy/.env` — пароли. Сохраните копию вне сервера.
- `deploy/backups` — копия базы раз в сутки, за две недели. Она лежит на той же
  машине: пропадёт сервер — пропадёт и она. Скачивайте её время от времени.
- Загруженные картинки и ролики в копию базы **не входят**, они в томе `wob_media`.
