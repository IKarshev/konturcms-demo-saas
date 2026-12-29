# KonturCMS Demo SaaS

Сервис принимает заявки, создаёт временные демо-площадки KonturCMS в Docker и отправляет клиентам письмо с доступом. Для каждой площадки создаются отдельная база MySQL/MariaDB, пользователь БД, storage-volume и домен вида `demo1.konturcms.local`.

Стек: PHP 8.5.13+, Symfony 8.1, Doctrine ORM, Symfony Messenger, FrankenPHP, Supervisor, Docker API. Сами демо работают в отдельном Laravel-образе KonturCMS.

## Структура развёртывания

Рабочий Compose находится **на уровень выше этого README**:

```text
konturcms-demo-saas.local/
├── .env                     # Настройки Docker Compose, интеграции и секреты
├── .env.example             # Пример настроек развёртывания
├── docker-compose.yml       # Рабочий сервис php
└── www/                     # Этот проект
    ├── .env                 # Значения по умолчанию Symfony
    ├── bin/console
    ├── demo/
    │   ├── laravel.env      # Шаблон окружения демо
    │   ├── start.sh         # Инициализация Laravel и запуск Supervisor
    │   └── runtime/         # Индивидуальные env-файлы площадок
    ├── migrations/
    ├── src/
    └── tests/
```

Все команды `docker compose` ниже выполняются из каталога с **родительским `docker-compose.yml`**, а не из `www`. Файлы `www/compose*.yaml` относятся к базовому шаблону Symfony Docker и не описывают рабочий SaaS-стек.

## Требования

- Docker Engine с Docker Compose и доступом к Docker socket.
- Общая внешняя Docker-сеть, доступная SaaS, демо, Traefik, MySQL/MariaDB и Elasticsearch.
- Запущенные Traefik, MySQL/MariaDB, Elasticsearch и SMTP-сервер; для локальной почты используется Mailpit.
- Уже созданная БД самого SaaS. Учётная запись БД должна иметь права создавать и удалять базы и пользователей демо и выдавать им права.
- DNS или локальное разрешение имён для SaaS и всех `demoN.<DEMO_BASE_DOMAIN>`. Одна запись `hosts` для `demo1` не покрывает остальные площадки.
- HTTPS на Traefik. Laravel в демо настроен на HTTPS за этим прокси.
- Доступ к реестру образов Nexus при первоначальной загрузке и обновлении образа.

SaaS получает `/var/run/docker.sock` хоста и управляет контейнерами через Docker API. Этот сервис следует размещать в доверенном окружении.

## Первоначальный запуск

1. Подготовьте общие сервисы, сеть, DNS и БД SaaS.
2. В каталоге развёртывания создайте `.env` на основе `.env.example`, если его ещё нет, и заполните параметры ниже.
3. Сгенерируйте секрет JWT и сохраните результат в `DEMO_JWT_SECRET`:

   ```sh
   openssl rand -hex 32
   ```

4. Загрузите Laravel-образ на Docker-хост:

   ```sh
   docker login package.kontur-nsk.ru
   docker pull package.kontur-nsk.ru/konturcms-demo/konturcms-demo:latest
   ```

5. Соберите и запустите SaaS, установите зависимости и примените миграции:

   ```sh
   docker compose build php
   docker compose up -d php
   docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
   docker compose exec php supervisorctl -c /app/frankenphp/supervisord.conf restart demo-provision:* demo-expiration
   ```

6. Проверьте процессы:

   ```sh
   docker compose exec php supervisorctl -c /app/frankenphp/supervisord.conf status
   ```

Должны работать `symfony`, `demo-expiration` и два воркера `demo-provision_00` и `demo-provision_01`. Workers могут завершаться с ошибками до готовности БД и миграций; после подготовки перезапустите их указанной командой.

## Переменные окружения

### Параметры родительского `.env`

| Переменная | Назначение / пример |
| --- | --- |
| `DEMO_IMAGE` | `package.kontur-nsk.ru/konturcms-demo/konturcms-demo:latest` |
| `DEMO_BASE_DOMAIN` | Базовая зона демо, локально `konturcms.local` |
| `DEMO_HOST_FILES` | Абсолютный путь **на Docker-хосте** к `www/demo`; по умолчанию `${PWD}/www/demo` |
| `DEMO_HTTP_PORT` | Внутренний HTTP-порт Laravel-образа, по умолчанию `80` |
| `DEMO_TTL_SECONDS` | Время жизни площадки от момента резервирования, по умолчанию `10800` (3 часа) |
| `DEMO_POLL_SECONDS` | Интервал очистки просроченных площадок, по умолчанию `5` секунд |
| `DEMO_ELASTICSEARCH_HOST` | Адрес Elasticsearch в Docker-сети: `http://konturcms-common-elasticsearch:9200` |
| `DEMO_JWT_SECRET` | Секрет подписи API-токенов, минимум 32 байта |
| `BITRIX24_WEBHOOK_URL` | Полный адрес входящего вебхука Bitrix24; пустое значение отключает отправку |
| `MAILER_DSN` | SMTP для писем SaaS, локально `smtp://konturcms-common-mailpit:1025` |
| `DEMO_MAIL_FROM` | Отправитель писем, локально `demo@konturcms.local` |
| `DBHost`, `DBName`, `DBLogin`, `DBPassword` | Подключение SaaS к общей MySQL/MariaDB |
| `DEMO_DB_SERVER_VERSION` | Версия сервера Doctrine, по умолчанию `10.11.19-MariaDB` |
| `COMPOSE_COMMON_PROJECT_NAME`, `COMPOSE_NETWORK_NAME` | Формируют имя общей сети: `<project>_<network>` |
| `PROJECT_HOST` | Домен самого API SaaS для Traefik |
| `PROJECT_CERT_RESOLVER` | TLS certificate resolver Traefik; также передаётся в `DEMO_CERT_RESOLVER` |
| `SERVER_TIMEZONE` | Часовой пояс контейнера SaaS |
| `PHP_ENV` | Окружение Symfony, по умолчанию `dev` в текущем Compose |
| `UID`, `GID` | Владелец зависимостей в `www/vendor`, по умолчанию `1000:1000`. Compose запускает установку зависимостей при старте сервиса. |

Compose передаёт параметры БД как `DEMO_DB_*`, сеть как `DEMO_DOCKER_NETWORK`. Symfony использует `MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0` из `www/.env`; таблица очереди создаётся миграцией.

Секреты вебхука, SMTP и JWT не публикуйте в README или репозитории. В `www/.env` храните только безопасные значения по умолчанию; настройки развёртывания и реальные секреты задавайте отдельно.

### Переменные внутри демо

`demo/laravel.env` копируется в `demo/runtime/<ID>.env` и подключается в контейнер как `/var/www/.env`. Адреса, БД и секреты подставляются из переменных контейнера:

- `APP_URL` — `https://demoN.<DEMO_BASE_DOMAIN>`; `ASSET_URL` равен `APP_URL`.
- База, логин БД и пароль индивидуальны для площадки.
- `BITRIX24_WEBHOOK_URL` — вебхук SaaS через `DEMO_BITRIX24_WEBHOOK_URL`.
- `BITRIX24_DEAL_CATEGORY_ID=17`, `BITRIX24_DEAL_STAGE_ID=`.
- `BITRIX24_SOURCE_ID=WEB`, `BITRIX24_FEEDBACK_FORMS=project`.
- `DEMO_ADMIN_LOGIN=demo-admin`, `DEMO_ADMIN_PASSWORD` — случайный пароль.

Изменение шаблона применяется к новым площадкам. Уже созданные env-файлы автоматически не обновляются.

### Логи SaaS

API и фоновые обработчики пишут сообщения уровня `info` и выше в `/app/var/log/<APP_ENV>-ГГГГ-ММ-ДД.log`. Symfony создаёт новый файл каждый день и хранит до 14 файлов для каждого окружения. Том `symfony_var` сохраняет логи при пересоздании контейнера.

```sh
# Следить за текущим логом SaaS
docker compose exec php sh -c 'tail -F "var/log/${APP_ENV:-dev}-$(date +%F).log"'

# Посмотреть ошибки за сегодня
docker compose exec php sh -c 'grep -E "\.(ERROR|CRITICAL|ALERT|EMERGENCY):" "var/log/${APP_ENV:-dev}-$(date +%F).log"'
```

## API и JWT

### Выпуск токена

```sh
# На сутки (по умолчанию)
docker compose exec php php bin/console app:jwt:create

# На час
docker compose exec php php bin/console app:jwt:create --ttl=3600
```

Команда печатает JWT. `--ttl` задаётся в секундах: от `1` до `31536000`. Подпись — HS256; проверяются срок действия, подпись и назначение токена. Замена `DEMO_JWT_SECRET` делает ранее выпущенные токены недействительными.

Храните токен на сервере приложения, которое обращается к SaaS. Не встраивайте общий JWT в публичный JavaScript.

### Создание заявки

```sh
curl --request POST 'https://<домен-saas>/lead/add' \
  --header 'Authorization: Bearer <JWT>' \
  --header 'Content-Type: application/json' \
  --data '{
    "name": "Иван",
    "phone": "+7 (999) 777-66-55",
    "email": "client@example.com",
    "message": "Хочу попробовать систему"
  }'
```

| Поле | Требования |
| --- | --- |
| `name` | Обязательное, непустое, максимум 255 символов |
| `phone` | Обязательный российский номер; пробелы, скобки и дефисы удаляются, `8`/`+7` нормализуются в `7` |
| `email` | Обязательный корректный email, максимум 254 символа; сюда отправляются доступы |
| `message` | Необязательная строка, максимум 16777215 байт |

Успех — HTTP `200`:

```json
{"message":"Заявка добавлена в очередь."}
```

Это подтверждение сохранения заявки и постановки в очередь, а не готовности демо. Развёртывание выполняется worker-процессом.

- `401` — Bearer-токен отсутствует, неверен или просрочен; ответ содержит `WWW-Authenticate: Bearer`.
- `422` — ошибки полей; ответ содержит массив `errors` с именами полей.
- `400` / `415` — возможны при некорректном JSON или неподдерживаемом формате запроса.

## Как создаётся площадка

1. API проверяет JWT и поля заявки, сохраняет заявку.
2. До постановки в очередь синхронно ищет контакт Bitrix24 по email/телефону или создаёт его, затем создаёт сделку «Первичная сделка — <имя>». Ошибка CRM логируется и не блокирует очередь.
3. Messenger передаёт ID заявки worker-процессу `demo-provision`.
4. Worker резервирует свободный домен `demoN`, создаёт БД, пользователя БД, env-файл и контейнер с отдельным storage-volume.
5. В контейнере выполняются:

   ```text
   config:clear → key:generate при пустом APP_KEY → demo:seed --fresh
   → настройки Elasticsearch → elastic:reindex
   → users:admin → optimize:clear → маркер инициализации
   → storage:link при необходимости → запуск nginx/PHP через Supervisor
   ```

6. Для Elasticsearch задаются хост из окружения, префикс `konturdemo_<ID площадки>`, все шесть индексов (`news`, `pages`, `products`, `categories`, `questions`, `services`) и поисковое ядро `elasticsearch`.
7. Worker ждёт маркер `storage/.demo-initialized` и успешный ответ страницы `/admin/login`. Проверки идут раз в 2 секунды, максимум 450 попыток (около 15 минут). Таймаут Docker API — 920 секунд.
8. На email заявки отправляется HTML-письмо с текстовой версией: домен, ссылка входа, логин `demo-admin`, случайный пароль.
9. При наличии ID первичной сделки в её таймлайн Bitrix24 добавляется HTTPS-ссылка на площадку.

Маркер предотвращает повторный сидинг и смену пароля при обычном перезапуске контейнера. `--fresh` применяется при первой инициализации новой площадки.

## Почта и Mailpit

Для локальной проверки:

```dotenv
MAILER_DSN=smtp://konturcms-common-mailpit:1025
DEMO_MAIL_FROM=demo@konturcms.local
```

SaaS должен видеть Mailpit по этому имени в общей Docker-сети. Письма просматриваются в интерфейсе Mailpit, опубликованном вашим общим стеком. Mailpit перехватывает письма: во внешние почтовые ящики они не уходят.

Для реальной доставки замените `MAILER_DSN` на SMTP вашего провайдера и задайте разрешённого отправителя. Настройки почты SaaS и `MAIL_*` внутри Laravel-демо независимы.

Ошибка SMTP считается ошибкой создания площадки: текущий процесс выполняет очистку ресурсов, а Messenger может повторить задачу. Отдельного механизма гарантированно однократной отправки письма нет.

## Управление площадками

```sh
# Все зарегистрированные площадки: ID, домен, статус, время истечения
docker compose exec php php bin/console app:demo:list

# Удалить по домену
docker compose exec php php bin/console app:demo:delete demo1.konturcms.local

# Или по ID из списка
docker compose exec php php bin/console app:demo:delete <ID>

# Однократно обработать истёкшие и неудачные площадки
docker compose exec php php bin/console app:demo:expire

# Непрерывная очистка (обычно уже запущена Supervisor)
docker compose exec php php bin/console app:demo:expire --watch
```

Список включает `provisioning`, `running` и `failed`, чтобы незавершённые площадки тоже можно было найти и удалить. Время истечения выводится как хранится в БД; подпись часового пояса в таблице отсутствует.

Удаление **без дополнительного подтверждения** убирает контейнеры с меткой резервирования, БД, пользователя БД, storage-volume, runtime env-файл и запись площадки. Домен освобождается. История заявки сохраняется. Используется тот же механизм, что у автоматической очистки.

Elasticsearch-индексы с префиксом площадки текущая очистка не удаляет. `docker compose down` останавливает SaaS, но не удаляет созданные им демо: они не являются сервисами этого Compose.

## Обновление образа и настроек

Worker не скачивает отсутствующий образ автоматически. Сначала загрузите нужный образ на Docker-хост:

```sh
docker pull package.kontur-nsk.ru/konturcms-demo/konturcms-demo:latest
```

Новые площадки используют локальный образ, на который сейчас указывает `DEMO_IMAGE`. Существующие контейнеры после `pull` остаются на прежнем образе. Для воспроизводимых развёртываний можно указать конкретный тег версии.

После изменения родительского `.env` пересоздайте сервис: обычный `restart` не обновляет окружение контейнера.

```sh
docker compose up -d --no-deps --no-build --pull never --force-recreate php
```

После изменений PHP-кода, зависимостей или конструктора сервисов обновите кеш и workers после полного старта контейнера:

```sh
docker compose exec php php bin/console cache:clear --no-debug
docker compose exec php supervisorctl -c /app/frankenphp/supervisord.conf restart demo-provision:* demo-expiration
```

## Диагностика

```sh
# Логи API, workers и SMTP/CRM ошибок
docker compose logs --tail=200 php

# Статус процессов
docker compose exec php supervisorctl -c /app/frankenphp/supervisord.conf status

# Состояние площадок
docker compose exec php php bin/console app:demo:list

# Неудачные сообщения Messenger
docker compose exec php php bin/console messenger:failed:show

# Повторить выбранное сообщение после исправления причины
docker compose exec php php bin/console messenger:failed:retry <ID> --force

# Контейнеры демо на Docker-хосте
docker ps -a --filter label=com.konturcms.demo.reservation

# Логи конкретной площадки
docker logs --tail=100 <контейнер-демо>
```

Если запрос вернул `200`, а демо не готово, проверьте `demo-provision`, сообщения failed transport и логи инициализации Laravel. Частые причины: отсутствующий локальный образ, недоступные БД/Elasticsearch, ошибка сидинга, SMTP или неверный `DEMO_HOST_FILES`.

Если запросы админки уходят по HTTP, проверьте актуальность `demo/start.sh`, HTTPS-домен, TLS-роутер Traefik и наличие `fastcgi_param HTTPS on;` в nginx демо. Текущая схема предполагает внешний доступ к демо по HTTPS.

Если не появилась сделка, проверьте заполненность вебхука, доступ к контактам и сделкам и наличие воронки `17`. Если первичная сделка не создана, её ID не сохраняется и ссылка на демо в Bitrix24 не добавляется. Автоматического повтора CRM-отправки отдельно от заявки нет.

## Проверки при разработке

```sh
docker compose exec php vendor/bin/phpunit
docker compose exec php php bin/console lint:container
```

Тесты покрывают валидацию заявки и телефонов, Bearer/JWT, формат сделки и ссылки Bitrix24, содержимое и экранирование письма. Для проверки полной цепочки нужны Docker, общие сервисы и Mailpit; unit-тесты не подтверждают доступность внешних интеграций.

## Лицензия

Проект основан на Symfony Docker (FrankenPHP/Caddy). Условия лицензии находятся в [LICENSE](LICENSE).

## Региональные демо

Для новых площадок нужен образ с поддержкой `MULTIREGION_CONFIG_PATH` (проверен `konturcms-demo:1.1.0`). Экспортируйте JSON версии 1 в настройках мультирегиональности и замените `demo/multiregion.json` в проекте SaaS. Используйте только демонстрационные контакты. Файл содержит города, контакты, справочник переменных и их собственные значения. В примере есть переменная `manager_email`.

При создании площадки SaaS читает файл один раз. Из активных городов формируются явные правила `Host` для HTTP и HTTPS. Основной адрес доступен всегда. Копия `demo/runtime/<ID>.json` подключается только для чтения как `/run/config/multiregion.json`. Сиды используют эту копию при первом запуске. При удалении площадки удаляется и копия. Изменения исходного JSON применяются к новым площадкам. Смена поддоменов в админке уже запущенного демо не обновляет Docker labels.

Для локальной проверки первой площадки добавьте в `/etc/hosts`:

```text
127.0.0.1 demo1.konturcms.local barnaul.demo1.konturcms.local omsk.demo1.konturcms.local
127.0.0.1 tomsk.demo1.konturcms.local kemerovo.demo1.konturcms.local krasnoyarsk.demo1.konturcms.local
```

Замените `demo1` номером из `php bin/console app:demo:list` для другой площадки. В DNS нужны записи и для вложенных имён. Сертификат `*.konturcms.local` не покрывает `*.demo1.konturcms.local`. Локальный Traefik без собственного сертификата выдаёт предупреждение браузера.
