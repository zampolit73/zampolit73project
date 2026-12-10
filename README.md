# zampolit73project

Production PWA-приложение на Laravel + Inertia + Vue.

**Production:** https://zampolit73.duckdns.org

## Buyer Radar — сохранённый план развития IRLIX Intelligence

**Важно: это запланированный MVP, а не уже выпущенная функция.**
Цель — бесплатно находить **новых прямых покупателей IT-аутстаффинга**
по публичным закупкам, кейсам IT-подрядчиков и проверяемым сигналам
Vacancy Source. **Не строим CRM и не интегрируемся с текущей CRM.**
Подробный контекст решений из обсуждения, ограничения 0 ₽ новых
подписок/API, схема MVP, этапы, приёмка и инструкция для нового чата:

➡️ **[docs/IRLIX_BUYER_RADAR_CONTEXT.md](docs/IRLIX_BUYER_RADAR_CONTEXT.md)**



## Что сейчас работает

- Laravel 13 на PHP 8.3;
- Inertia.js 3 + Vue 3;
- Vite 7 + Tailwind CSS 4;
- SQLite;
- Nginx + PHP-FPM без Docker;
- HTTPS через Let's Encrypt / Certbot;
- installable PWA: manifest, service worker, offline fallback;
- Web Push через VAPID;
- страница `/tests` для проверки push-подписки и тестовой отправки;
- push администраторам после успешного production deploy;
- раздел `/projects` с клиентскими инструментами;
- массовый BMP → Quake 1 MIP конвертер с ZIP-выгрузкой;
- внутренний проект каталога публичных презентаций ИТ-директоров без хранения самих файлов;
- «Рейтинг Коммерсанта» — общая SQLite-база рейтинга топ-менеджеров с редактируемыми LinkedIn-ссылками, вкладками направлений и ответственными за работу;
- `Vacancy Source` — асинхронное расследование вакансий с Telegram Bot, database queue, Telegram MTProto Reader, отдельным Habr Career provider, web-search через Bing RSS, детерминированным scoring, источниками и историей;
- авторизация по username/password с двумя ролями: `admin`, `user`;
- атомарные release-директории с `current` symlink;
- GitHub Actions: test → build → deploy → health checks (включая Vacancy Source web/Habr provider probes) → admin push.

## Основные страницы

| URL | Доступ | Назначение |
| --- | --- | --- |
| `/` | публичный | главная, персональное приветствие авторизованного пользователя, часы Москва / Ульяновск / Берлин |
| `/projects` | авторизованный | каталог проектов |
| `/projects/bmp-to-mip` | авторизованный | массовая конвертация BMP → Quake 1 MIP, выполняется локально в браузере |
| `/projects/cio-presentations` | авторизованный | полный доступ к каталогу презентаций, источникам, сканированию и действиям проекта |
| `/projects/kommersant-ranking` | авторизованный | общая рабочая база рейтинга топ-менеджеров «Коммерсанта»: вкладки, LinkedIn, ответственные и кандидаты на проверку |
| `/projects/vacancy-source` | авторизованный | расследование вакансии: live-status, Telegram + Habr Career + web evidence, кандидаты конечного клиента, источники и история |
| `/login` | гость | вход |
| `/admin/users` | admin | список аккаунтов, создание пользователей и управление привязкой Telegram через одноразовые коды |
| `/design-system` | admin | каталог UI-компонентов и дизайн-системы |
| `/tests` | admin | служебные проверки, сейчас Web Push |
| `/up` | публичный | Laravel health endpoint |

Push API находится под auth middleware: `/push/config`, `/push/subscriptions`, `/push/test`.

Production deploy настраивает Telegram webhook `POST /api/telegram/bot/webhook` с проверкой `X-Telegram-Bot-Api-Secret-Token`. `/start`, привязка и `/status` отвечают прямо в webhook response, без исходящего запроса с VPS. Systemd-процесс бота сохраняет watchdog зависших задач.

## Быстрый локальный запуск

Требования: PHP 8.3+, Composer, Node.js 22+, npm, SQLite extensions для PHP.

```bash
composer install
npm install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate
php artisan queue:work database --queue=vacancy-source --sleep=1 --tries=1 --timeout=330
npm run dev
```

Тесты:

```bash
vendor/bin/phpunit
```

Production frontend build:

```bash
npm run build
```

## Production

Production работает напрямую на Ubuntu:

```text
Internet
   |
   | 80 / 443
   v
Nginx
   |
   v
PHP 8.3-FPM
   |
   v
Laravel 13
   |
   +-- SQLite
   +-- Inertia / Vue
   +-- Web Push (VAPID)
   +-- Database queue worker (Vacancy Source)
   +-- Telegram Bot webhook + stale-job watchdog (Vacancy Source)
```

Persistent state:

```text
/var/www/zampolit73project/
├── current -> releases/<git-sha>
├── releases/
└── shared/
    ├── .env
    ├── database/database.sqlite
    └── storage/
```

Сертификаты Let's Encrypt находятся в `/etc/letsencrypt/`. Автопродление выполняет `certbot.timer`.

## Deploy

Push в `main` запускает `.github/workflows/deploy.yml`. Backend CI и Frontend Build идут параллельно; после них production проходит отдельные стадии Package → Deploy → Health Check → Notify.

Если в `main` быстро приходят несколько коммитов, предыдущие running/queued production runs автоматически отменяются: до production доходит только самый свежий push.

Последовательность:

```text
Backend CI ─────┐
                ├──> Package ──> Deploy ──> Health Check ──> Notify
Frontend Build ─┘
```

Backend CI запускает Composer и PHPUnit. Frontend Build независимо запускает npm/Vite. Package объединяет проверенный backend/source с собранным `public/build`, после чего Deploy активирует release на VPS. Отдельный Health Check проверяет production снаружи, и только затем Notify отправляет push администраторам.

Обычные повторные deploy ускорены: dependency download caches сохраняются в Actions, VPS не повторяет apt provisioning, при неизменном Composer lock переиспользуется `vendor/`, а Certbot не запускает issuance при уже существующем сертификате.

Deploy считается успешным только после зелёного GitHub Actions run и public HTTPS health check. Public checks ограничены короткими DNS/connect/request timeout'ами и выводят диагностику вместо зависания на десятки минут.

## Secrets и production state

GitHub repository secrets:

- `VPS_HOST`;
- `VPS_USER`;
- `VPS_PWD`;
- `TELEGRAM_BOT_TOKEN` — production BotFather token для Vacancy Source.

В Git нельзя коммитить:

- production `.env`;
- реальные пароли;
- приватные SSH-ключи;
- VAPID private key;
- DuckDNS token;
- production SQLite.

DuckDNS token приложению сейчас не нужен. Он понадобится только для автоматического обновления DNS при смене внешнего IP VPS.

## Пользователи

Production-пользователи живут только в SQLite на VPS.

Модель доступа: guest видит только главную `/` и `/login`; `user` получает `/projects` и полный функционал всех проектов; `admin` имеет тот же доступ к проектам плюс административные страницы сайта и управление пользователями.

Администратор создаёт пользовательские аккаунты через `/admin/users`, задавая логин, начальный пароль и необязательное имя для приветствия. Администратор может редактировать это имя у любого аккаунта; при пустом имени или для гостя главная показывает «Привет!». Логины, роли и пароли при этом не меняются. Миграция подставляет начальные имена только при однозначном совпадении известных вариантов логина; остальные имена задаются в админке. Созданный аккаунт всегда получает роль `user`; пароль хранится только в виде Laravel hash.

Администратор также может **удалить обычного пользователя** из списка: кнопка «УДАЛИТЬ», подтверждение точным логином. Удалять администраторов и самого себя запрещено даже прямым запросом к API. Удаление необратимо: учётная запись, сессии, push-подписки, Telegram-привязка и приглашения удаляются. **Исследования IRLIX Intelligence и их ревизии остаются в SQLite**, автор в них становится «Удалённый пользователь». **Расследования Vacancy Source и найденные кандидаты тоже сохраняются**, но у них больше нет владельца; назначения в других модулях сбрасываются. Удаление доступно только `admin` по `DELETE /admin/users/{user}` после подтверждения имени.


Seeder содержит dev/bootstrap пользователей `admin` и `user`, но production deploy **не запускает seeders**. Production credentials не должны храниться в Git.

## PWA и Web Push

PWA работает через HTTPS и включает:

- `/site.webmanifest`;
- `/sw.js`;
- offline fallback;
- standalone display;
- install prompt;
- pull-to-refresh;
- push notifications.

VAPID-ключи создаются один раз на сервере скриптом `scripts/ensure-vapid.php` и сохраняются в shared production `.env`.

Чтобы конкретное устройство получало push, администратор должен один раз открыть `/tests`, разрешить уведомления браузеру и создать push-подписку.

После каждого успешного deploy команда `php artisan push:deploy-success` отправляет push всем сохранённым подпискам пользователей с ролью `admin`.

## Структура репозитория

```text
app/
  Console/Commands/       Artisan commands
  Http/Controllers/       auth + push API
  Http/Middleware/        Inertia / access rules
  Models/                 User, PushSubscription
  Services/               WebPushService

config/                    Laravel app/auth/db/session/webpush
database/
  migrations/
  seeders/

public/
  site.webmanifest
  sw.js
  offline.html
  icon-192.svg
  icon-512.svg

resources/
  css/                    app styles + design system
  js/
    components/ui/
    composables/
    layouts/
    pages/
    navigation.js
    pwa.js
    push.js
  views/app.blade.php

routes/
  web.php
  console.php

scripts/
  ensure-vapid.php

tests/
  Feature/
  Unit/

.github/workflows/
  deploy.yml
```

## Документация

- `docs/ARCHITECTURE.md` — устройство приложения и request/data flow.
- `docs/PRODUCTION.md` — VPS, deploy, HTTPS, persistent state и эксплуатация.
- `docs/PWA_PUSH.md` — PWA, service worker, push и VAPID.
- `docs/TECHNICAL_DEBT.md` — известные ограничения и что стоит улучшить дальше.
- `docs/PROJECT_CONTEXT.md` — канонический полный handoff: решения, история, доступы, проекты, CIO scanner и deploy-правила.
- `docs/BMP_TO_MIP.md` — формат Quake MIP и поведение конвертера.
- `docs/CIO_PRESENTATIONS.md` — устройство каталога презентаций, лёгкого сканера и ограничения по трафику/безопасности.
- `docs/KOMMERSANT_RANKING.md` — импорт рейтинга «Коммерсанта», data model, LinkedIn-редактирование и assignment workflow.
- `docs/VACANCY_SOURCE.md` — текущее состояние Vacancy Source, Telegram Bot binding, очередь и границы следующих итераций.
- `AGENTS.md` — обязательные правила разработки для работы с репозиторием.

## Telegram Bot for Vacancy Source

The deploy selects `TELEGRAM_BOT_TRANSPORT=webhook`. GitHub Actions registers
`POST /api/telegram/bot/webhook` directly with Telegram, preserving pending
updates and enabling both `message` and `callback_query`. It verifies HTTPS,
secret authentication and the registered URL; setup errors fail the deploy.

The existing `zampolit73project-telegram-bot.service` still runs
`php8.3 artisan telegram:bot:poll`, but in webhook mode it only recovers stale
investigations. It never deletes the webhook or calls `getUpdates` in this mode.
Explicit `polling` remains available for environments with working outbound access.

The 2026-10-25 deployment diagnostics showed timeouts to both the DNS-selected
Telegram address and the previously working pinned `149.154.167.220` address.
Basic commands and account linking use webhook-response replies and do not need
that outbound route. JSON downloads, import confirmations and background pushes
still require outbound Bot API access; webhook setup alone does not repair them.
Use the website's JSON upload if Telegram downloads are unavailable.

Only the existing `TELEGRAM_BOT_TOKEN` secret is needed. No new bot, paid service
or public proxy is introduced. Safe local state is available with
`php8.3 artisan telegram:bot:diagnose --local-only`.

The Bot is only the user interface. Reading the user's work-chat history requires a separate MTProto Telegram Reader. The setup/handoff runbook is `docs/TELEGRAM_READER_SETUP.md`.

## Telegram Reader for Vacancy Source

Work-chat history is read by a separate Python/Telethon service, not by the Bot API. Admin setup lives at `/admin/telegram-reader`.

The Reader owns its MTProto session under `/var/lib/zampolit73-telegram-reader` and communicates with Laravel only through a local Unix socket. The admin page performs one-time phone/code/optional-2FA authorization and lets the admin choose the work Telegram folder. Selecting a folder starts a 90-day text-only backfill and periodic sync.

Credentials come only from GitHub Actions Secrets `TELEGRAM_READER_API_ID` and `TELEGRAM_READER_API_HASH`. Never commit or paste them into project files.


## IRLIX AI Sales — база заказчиков (MVP)

- Раздел для администратора на этапе пилота: `/projects/irlix-sales` (обычные аккаунты доступа к коммерческим контактам не имеют);
- общая база компаний в существующей SQLite (без сторонних CRM и API-ключей);
- добавление и редактирование карточки: название, ИНН, сайт, статус, приоритет, ответственный, ЛПР, источник, заметки, следующий шаг;
- поиск по названию, ИНН и контакту, фильтр по статусу, пагинация;
- ручной перенос гипотезы из `Vacancy Source` кнопкой «Сохранить гипотезу в IRLIX Sales»;
- предотвращение повторного добавления компании с одинаковым нормализованным названием, проверка уникального ИНН;
- проверки на уровне сервера: авторизация, допустимые статусы, корректность URL, валидный пользователь-ответственный и доступ только к своим расследованиям (у администратора — ко всем);
- AI в приложении не вызывается: исследования выполняются отдельно в ChatGPT Plus, пользователь переносит подтверждённые результаты вручную.

Новые таблицы создаёт миграция. Деплой не должен перезаписывать накопленные записи. Реальные коммерческие данные хранятся в серверной SQLite, **не в публичном GitHub**. Публичные исходники не являются приватным хранилищем данных.

## IRLIX Intelligence — исследования из чата ChatGPT

- Путь: `/projects/irlix-sales/research` (администратор сайта).
- ChatGPT Plus / обычный чат с GitHub-коннектором создаёт или обновляет
  `data/company-reports/<company-id>.json` в **публичном** репозитории.
- После push в `main` существующий CI/deploy публикует новый релиз; сервер
  читает JSON-отчёты локально из `data/company-reports`.
- Данные исследования **не импортируются в SQLite в этом MVP**; SQLite по-прежнему
  используется для отдельной базы заказчиков IRLIX Sales. Публикация не мгновенная:
  появление отчёта зависит от успешного deploy и health-check.
- Содержимое публично доступно всем через GitHub, даже если страница на сайте требует входа.
  Коммерческие секреты и непубличные персональные контакты сюда не загружать.

Настройка аналитика: `docs/IRLIX_ANALYST_CHATGPT.md`.
JSON-схема и правила: `data/company-reports/README.md`.

## Полный коммерческий формат IRLIX Intelligence

Исследования компаний отображаются в форме прежнего 10-раздельного OSINT-отчёта:
вывод по IT-аутстаффингу, реквизиты и финансы, доказательства, тендеры,
подрядчики/проекты, ЛПР и опубликованные корпоративные контакты, стек,
закупочный маршрут, стратегия выхода, коммерческий рейтинг A–D и CRM-вывод.
Смотрите `docs/IRLIX_ANALYST_CHATGPT.md` и `data/company-reports/README.md`.


## JSON-импорт исследований IRLIX (без отдельного AI API)

- Любой аутентифицированный сотрудник может открыть
  \`/projects/irlix-sales/research\` и загрузить один JSON из ChatGPT.
  Управление CRM \`/projects/irlix-sales\` остаётся только для администратора.
- Две группы данных: публичные Git-backed исследования из
  \`data/company-reports/*.json\` и **приватные импортированные** отчёты в
  persistent SQLite (\`company_research_imports\`,
  \`company_research_import_revisions\`). Данные не копируются из SQLite в Git.
- Перед импортом: клиентский предпросмотр, совпадение ИНН / идентификатора,
  разрешение на замену и подтверждение проверки человеком. При импорте
  сервер повторно проверяет формат, источники, размер и обязательные поля;
  непроверенные URL/сущности отклоняются.
- При повторном импорте сохраняется история версий, имя импортировавшего
  сотрудника и текущая версия; один пользовательский отчёт заменяет
  отображаемую публичную карточку того же юрлица, не удаляя Git-источник.
- JSON-экспорт текущей карточки доступен из интерфейса.
- **Удаление загруженной организации:** из карточки приватного исследования
  пользователь, впервые загрузивший его в SQLite, может удалить весь импорт
  вместе с историей ревизий (точное подтверждение названием компании).
  Администратор может удалить любой такой импорт. Другие пользователи — нет,
  даже если позже обновляли JSON. Удаление безвозвратное и не затрагивает
  другие организации, публичные отчёты или файлы GitHub: если был публичный
  оригинал, после удаления приватного переопределения он снова появится.
  Маршрут: `DELETE /projects/irlix-sales/research/imports/{researchImport}`.
  Если первоначальный загрузивший удалён, удалить импорт сможет администратор.
- Приватные данные доступны **всем авторизованным пользователям сайта**,
  но не гостям. Не использовать этот раздел как персональную CRM.
- JSON экспортный стандарт и настройка другого аккаунта ChatGPT:
  \`docs/IRLIX_ANALYST_CHATGPT.md\` и \`docs/IRLIX_COMPANY_REPORT_EXAMPLE.json\`.
- Файлы импорта не помещаются в web-root, оригинальные файлы не
  сохраняются на диск приложения: нормализованные отчёты пишутся в SQLite.
- Резервная копия SQLite перед миграциями остаётся обязательной; для
  отказоустойчивости нужен и внешний/off-site backup.


## Проверка и исправление JSON исследований (MVP)

В `/projects/irlix-sales/research` после выбора файла доступна кнопка
**«Проверить и исправить JSON»**. Авторизованный сотрудник может проверить
JSON из другого аккаунта ChatGPT **до сохранения**. Серверный
`POST /projects/irlix-sales/research/repair` возвращает канонический документ,
список исправлений и предупреждения. Он **не сохраняет** исходный/исправленный
файл и не создаёт версию в SQLite. Затем можно скачать исправленный
`<id>.json` либо, проверив информацию и подтвердив согласие, сохранить
уже исправленный вариант обычной формой импорта.

Поддерживаемые известные несовпадения имён полей:

- `projects.description/url` → `details/source_url`;
- `buying_signals.title/finding/url` → `signal/details/source_url`,
  отсутствие доказательности трактуется консервативно как уровень `C`;
- `financials.revenue/net_profit` → `revenue_rub/profit_rub` **только в RUB**;
- `contractors.confirmed_external_development` → `confirmed` (подтверждает
  внешний подряд, **не** именно аутстаффинг), `notes` → `note`;
- дополнительные поля проектов/сигналов/подрядчиков/шагов частично переносятся
  в текстовые поля; `sales_plan.audience/goal` → `target/action`.

Неоднозначные поля с разными значениями, недопустимые ссылки, неверный
ИНН/ID и неполные обязательные данные **отклоняются**, а не исправляются
наугад. Неподдерживаемые поля показываются как предупреждения: их
содержимое нужно сохранить или проверить вручную до сохранения версии.
Исправленный файл повторно проходит **ту же строгую серверную валидацию**,
что веб-импорт и Telegram-бот. Ни ИИ, ни платные API не нужны.

## Telegram: импорт JSON-исследований в IRLIX Intelligence

В существующем private Telegram Bot (он также обслуживает Vacancy Source)
поддерживаются документы \`.json\` со схемой IRLIX Sales Analyst v1.
Сотрудник сначала привязывает Telegram к личной учётной записи сайта через
\`/start КОД\` (код выдаёт администратор в \`/admin/users\`).
Для инструкции по загрузке используется команда \`/import\`.

1. В своём ChatGPT сотрудник формирует анализ и скачивает JSON до 256 КБ.
2. Отправляет JSON **документом в личный чат** действующего бота.
3. Бот скачивает файл через Telegram API, проверяет схему/источники/ИНН
   той же PHP-службой, что и импорт с сайта, и возвращает предварительный
   просмотр + кнопки \`Сохранить / Обновить\` и \`Отмена\`.
4. Только после нажатия кнопки подтверждения создаётся новая версия SQLite.
   При совпадении с существующей компанией прямо указывается обновление.
5. Бот отвечает ссылкой на \`/projects/irlix-sales/research\`; ни файл, ни
   содержимое импорта не отправляются в публичный GitHub.

Безопасность: чужие и непривязанные Telegram ID, групповые чаты, файлы не JSON,
слишком большие или некорректные JSON не импортируются. Кнопка привязана к
отправителю, чату, аккаунту сайта и одноразовому токену; действует 30 минут.
Повторное нажатие идемпотентно, отмена ничего не меняет. Временное содержимое
удаляется из pending-записи после подтверждения/отмены/истечения срока
(просроченные записи очищаются при следующем получении JSON).
В Telegram, в отличие от локальной формы сайта, файл временно проходит через
облачную инфраструктуру Telegram. Не пересылайте туда особо чувствительные данные.

Транспорт production — webhook с message и callback_query; ни нового бота,
ни нового API-токена, ни отдельного AI API не требуется. Скачивание JSON и
подтверждения импорта по-прежнему требуют исходящего доступа VPS к Telegram. Подробности: \`docs/ARCHITECTURE.md\`.


### Подтверждения импорта Telegram и повторная отправка

После нажатия «Сохранить/Обновить» бот фиксирует результат в SQLite и
**отправляет отдельное подтверждение с названием компании и номером версии**.
Только после успешной отправки ответа кнопки под старым сообщением скрываются.
Если Telegram не доставил подтверждение, long poller не подтверждает этот
callback update и повторяет отправку. Повтор не создаёт новую версию:
результат и исходный номер версии сохраняются в базе заявок.

Если пользователь успел нажать старую кнопку повторно, бот отвечает, что
исследование уже сохранено (с номером исходной версии, если он есть);
после отмены сообщает, что импорт был отменён. Старые заявки, созданные до
обновления, не имеют сохранённого номера версии и показывают результат
без неподтверждённого исторического номера.

Для проверки истории отправьте вторую версию JSON с тем же ИНН, но с
изменением полезного содержимого. Бот должен предложить «Обновить», а
SQLite создать вторую ревизию. История v1 сохраняется.


## IRLIX Intelligence — пакетный ZIP-импорт

По адресу `/projects/irlix-sales/research` авторизованные пользователи могут
выбрать ZIP с 1–20 JSON-исследованиями (каждый до 256 КБ, архив до 2 МБ).
Сервис проверяет все файлы, исправляет известные несовпадения полей
из ChatGPT-отчётов, предотвращает дубликаты по ID/ИНН и сохраняет пакет
атомарно в закрытой SQLite. Замена ранее существующих карточек требует
отдельного подтверждения, история ревизий сохраняется.
Одиночный JSON-импорт также автоматически нормализует поддерживаемые алиасы.


## IRLIX Sales Hub module
Closed contact workspace under `/projects/sales-hub`, explicitly granted managers and admins only. Admin XLSX import and filtered export. See [Sales Hub design and acceptance](docs/SALES_HUB.md). Code only; production data must never be committed. Deployment status is verified separately.


## IRLIX Intelligence — JSON Repair 2.0 и комплект аналитика

- На странице исследований доступен ZIP-комплект: универсальный промт, канонический пример и JSON Schema. Комплект можно использовать в другом аккаунте/чате или другой модели без GitHub-коннектора.
- Сервер распознаёт известную альтернативную структуру `company_identity.selected_entity` + `research_metadata` и конвертирует её в v1, не повышая достоверность неподтверждённых сигналов. Произвольные форматы и смешанные структуры не поддерживаются автоматически.
- Конверсия выполняется через «Проверить и исправить JSON», не пишет в БД. Сотрудник сверяет предупреждения с оригиналом и подтверждает уже канонический файл. Неизвестное/неперенесённое не подменяется выдуманными данными; исходный файл хранит сотрудник.
- Старые валидные v1 и исправление известных алиасов продолжают работать. Для ZIP с альтернативным файлом сначала выполните индивидуальную проверку и замените его исправленным JSON. Атомарность пакета и строгая серверная валидация остаются.
- Дополнительных AI API, внешних сервисов и миграций нет.


## IRLIX Intelligence — JSON Repair 2.1: вставка текста

На странице исследований можно выбрать «Вставить JSON» вместо загрузки файла.
Скопируйте один полный JSON-объект из ответа ChatGPT (обычный текст или один блок Markdown).
Браузер убирает только внешнее ограждение Markdown, проверяет синтаксис и лимит UTF-8 256 КБ,
создаёт временный File в памяти и передаёт его в существующий защищённый repair endpoint.
Сохранение требует серверной проверки, предпросмотра, подтверждения источников и согласия на обновление при дубликате.
Редактирование текста или смена режима сбрасывают предыдущий результат и согласия.
Новые API, миграции, платные инструменты ChatGPT и сохранение текста в localStorage не нужны.
ZIP и обычная загрузка файлов остаются. Комплект аналитика автоматически включает обновлённый промт.


## Design System 2.0 — этап 1: безопасная система тем

Администратор управляет оформлением через `/admin/appearance`. Общая тема сотрудников
хранится в `workspace_appearance`, личная настройка текущего администратора — в
`users.personal_theme` (NULL означает наследование). Доступны Corporate Light,
Executive Navy, Executive Dark и Original Zampolit. Исходно общая тема Corporate Light;
личная Executive Dark устанавливается только однозначно определённому существующему
администратору. Гости видят оригинальную тему. Неизвестная тема возвращает Original.
Переключение личной темы не меняет общую, а редактор предпросмотра не сохраняет выбор до явного применения.
На первом этапе только навигация, главная, каталог и настройки оформления используют новые стили;
внутренние страницы рабочих инструментов оставлены без изменений. Темы не меняют API,
данные, права доступа или маршруты существующих модулей. Полная адаптация внутренних экранов
требует последующего визуального и функционального тестирования.


### Design System 2.0 — этап 2: IRLIX Intelligence

Экран `IrlixResearch` добавлен в список адаптированных страниц. Изменения только в отдельном CSS и allowlist оформления; компонент исследования, формы, обработчики, серверные маршруты и правила импорта/экспорта/удаления не изменены. Original Zampolit сохраняет прежние стили. Остальные модули пока остаются на исходном оформлении. Автоматические регрессии и визуальная проверка всех тем обязательны перед дальнейшим расширением.


### Design System 2.0 — этап 3: Sales Hub

Пять экранов Sales Hub (контакты, компании, аналитика, импорт XLSX, доступ) адаптированы через отдельные CSS-правила. Исходный hub.css, Vue-компоненты, обработчики и серверная логика не изменены. Original сохраняет исходное оформление. Таблицы сохраняют горизонтальную прокрутку, диалоги и каналы связи — существующую разметку. Новые или неизвестные страницы не подключаются автоматически. Перед слиянием необходимы CI и проверка браузера; в частности, импорта, фильтров, назначения ответственных и копирования контактов на тестовых данных.


### Design System 2.0 — этап 4: Vacancy Source

Экран `VacancySource` адаптирован отдельным CSS: форма запуска расследования, шаги pipeline, статусы, кандидаты конечных заказчиков и посредников, источники, история и мобильная компоновка. Исходный Vue-компонент, очередь, правила оценки, Telegram/Habr/web providers, отмена и импорт гипотез не изменены. Original Zampolit использует исходные стили. Перед выпуском обязательны проверки четырёх тем на синтетических примерах: пустое состояние, ожидающий/выполняющийся/завершённый/ошибочный/отменённый запрос, длинные источники, недоступный приватный источник, права администратора/сотрудника, экран 320px. Не запускать реальные внешние расследования ради визуального теста.


### Design System 2.0 — этап 5: Рейтинг Коммерсанта

Экран `KommersantRanking` подключён через отдельный CSS: обзор, направления, фильтры, таблицы руководителей и кандидатов, LinkedIn, ответственные, история, пагинация и семантические статусы. Широкие таблицы прокручиваются внутри контейнера; на мобильных устройствах поля фильтров располагаются вертикально. Исходный CSS, Vue, серверные обработчики и данные не изменены. Original сохраняет прежнее оформление.

Этапы 2–5 собраны в общий PR к main для запуска существующего CI без деплоя. До публикации проверить четыре темы, роли admin/user, размер экрана 320px, поиск/фильтры, редактирование LinkedIn, взятие и снятие своей записи, сохранение защиты чужих назначений. Использовать тестовые данные, не менять рабочие записи ради визуального контроля.


### Design System 2.0 — этап 6: рабочие и административные экраны

Подключены четыре страницы: `CioPresentations`, `IrlixSales`, `AdminUsers`, `AdminTelegramReader`. Отдельный CSS адаптирует каталог презентаций, источники, фильтры, базу заказчиков, редактор компании, управление пользователями и Telegram Reader. QR-код остаётся чёрно-белым во всех темах. Действующие формы, контроллеры, назначения, авторизация, Telegram-сессии и рабочие данные не изменены.

Утилита `BmpToMip`, тестовые страницы `Tests`, `DesignSystem`, гостевой `Login` и неизвестные компоненты сохраняют исходный дизайн внутренних экранов. Внешняя навигация использует выбранную тему после авторизации. Это намеренное ограничение, а не пропущенная адаптация.

Перед выпуском: полный CI для совокупного пакета и визуальная проверка всех четырёх тем на тестовых данных. Особое внимание — 320px, видимость кнопок, состояния ошибок, клавиатурная навигация, читаемость таблиц и сохранение исходных прав. Не создавать рабочие Telegram-сессии, не удалять реальные аккаунты/презентации и не изменять реальные компании для тестирования.


### Design System 2.0 — этап 7: браузерная приёмка

Отдельный PR workflow Workspace Browser QA создаёт временную SQLite в RUNNER_TEMP, использует только стандартные тестовые аккаунты, локальный Laravel на 127.0.0.1 и Chromium. Не использует VPS, production secrets или Telegram-сессии. Проверяет 15 экранов × 4 темы × 2 размера (1440 и 320 px), независимость персональной/общей темы, предпросмотр, отказ в доступе сотруднику, переключение способов импорта JSON, обработку некорректного JSON, серверный repair/download синтетического отчёта, фильтр Sales Hub и состояние формы Vacancy Source без запуска расследования. Снимки доступны как краткоживущий артефакт CI. Наличие теста не означает, что он успешно пройден; проверять результат workflow на актуальном SHA. Скриншоты и сложные сценарии с заполненными карточками требуют дополнительной визуальной оценки.

### Удаление личных проектов

Страницы «Сказки Пушкина», «Читательский дневник» и «Привет, Стас!» удалены из каталога, меню и маршрутов. Исходные компоненты удалены; локальные записи дневника в браузере не очищаются принудительно. Остальные проекты и рабочая база не меняются.

### Быстрое переключение темы на главной

Любой авторизованный пользователь может выбрать Corporate (corporate-light), Dark (executive-dark), Original (original) или New Year (new-year) одним нажатием. «Как у команды» очищает личное предпочтение. PATCH /appearance/personal принимает только эти четыре значения либо null, сохраняет preference исключительно текущего аккаунта в существующем users.personal_theme. Общая тема по умолчанию и пять тем администратора сохраняются. Гости не видят переключатель. Изменений схемы БД нет.

### Design System 2.1 — New Year Edition

Пятая, добровольная тема доступна круглый год; не включается автоматически и не меняет существующие предпочтения. Зимняя тёмно-синяя палитра, золотые акценты и проверенные семантические цвета тёмной темы применяются к 15 адаптированным экранам. На главной — поздравление, декоративные ёлки, гирлянда и лёгкий снег; анимацию можно отключить, выбор хранится в браузере отдельно для аккаунта. Системный prefers-reduced-motion отключает анимацию. Рабочие модули не содержат праздничных анимаций. Нет миграций и изменений бизнес-данных. Браузерная матрица расширена до 15 × 5 × 2 = 150 проверок, дополнительно проверяется отключение анимации и возврат к общей теме.
