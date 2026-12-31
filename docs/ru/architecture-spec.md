---
created: 2026-11-28
status: done
tags: [federation, nextcloud_app, architecture, specification, onlyoffice, mesh]
---

# Архитектурная спецификация: `mesh_federation` (гибкая федерация для $N$ узлов Nextcloud + OnlyOffice)

## 1. Цель системы
Построить собственное приложение для Nextcloud, обеспечивающее:
1. **Произвольную масштабируемую топологию из $N$ независимых узлов `(Nextcloud + PostgreSQL + Redis + OnlyOffice DocumentServer)`** ($N \ge 2$, любые связи между парами/группами серверов: звезда, полный или частичный mesh).
2. **Стабильное совместное редактирование в реальном времени (Real-Time Co-editing)** без потери правок и откатов версий.
3. **Отказоустойчивость (Failover)** при падении любого узла (включая узел-источник документа) за счёт репликации версий и безопасного переключения координатора (`Master`).
4. **Гранулярный контроль доступа и видимости** без проблем встроенного `apps/federation` (никакой слепой выгрузки всей адресной книги, никакого хрупкого `oc_trusted_servers` с `shared_secret = NULL` и двойного WebDAV-перешаринга).

### 1.1. Целевое размещение компонентов в продакшене
Каждый узел федерации в промышленной эксплуатации состоит из **двух отдельных виртуальных машин**:
- **ВМ Nextcloud:** Ubuntu с нативно установленными **Nextcloud 31**, **PHP 8.2/8.3 (PHP-FPM)**, **PostgreSQL 14+** и **Nginx** (без Docker; здесь же при необходимости устанавливается `mf-nginx-apply`).
- **ВМ OnlyOffice DS:** отдельная ВМ **Ubuntu 22.04** с установленным **Docker**, где запущен контейнер **OnlyOffice DocumentServer**.
- Поэтому `ds_internal_url` указывает на адрес ВМ DS (например, `http://ds1-vm.corp.local:8080`), а не на `127.0.0.1`, а в тестовом стенде `code/dev-cluster` эта связка эмулируется отдельными сервисами `nc{i}-*` и `ds{i}` в сети `mesh_net`.

---

## 2. Базовые архитектурные принципы

### 2.1. Per-Resource Authority (Координатор на уровне документа)
В произвольном графе серверов единый глобальный «главный сервер» не обязателен. У каждого расшаренного документа/папки (`resource_uid`) есть:
- `origin_node_uid` — узел, создавший ресурс;
- `active_master_uid` — узел, чей `DocumentServer` **прямо сейчас** обслуживает активную real-time сессию редактирования этого документа;
- `epoch` — монотонно возрастающий счётчик смены владельца (`Master`);
- `revision` — монотонно возрастающий номер версии файла внутри текущей `epoch`;
- `content_hash` — `SHA-256` файла.

### 2.2. Единая точка правды при редактировании (Single Active DS Session)
Когда пользователь на любом узле `Node X` открывает общий документ:
1. Если `active_master_node_id == Node X`: сессия открывается на локальном `DS_X`.
2. Если `active_master_node_id == Node Y` (`Node Y` доступен):
   - `Node X` по защищённому S2S-каналу запрашивает у `Node Y` параметры сессии.
   - `Node Y` выдаёт единый `document.key` (детерминированный ключ активной сессии от `(resource_uid, epoch, session_nonce)`, ротируется только после закрытия сессии `status = 2` или при смене `epoch`, но не при промежуточном `ForceSave`), URL для скачивания документа с `Node Y`, URL `DS_Y`, `editorConfig.lang` (подставляется из `viewer_lang` **до подписи JWT**) и JWT-подпись от имени `DS_Y` + `callbackUrl` напрямую на `Node Y`. При обработке callback URL файла автоматически переписывается на `ds_internal_url` Master-узла, а вызовы `ForceSave` с ведомых узлов делегируются на Master по S2S.
   - Если браузеры площадки `X` не имеют прямого доступа к `DS_Y` (закрытый контур / NAT), `Node X` прозрачно проксирует статику/WebSocket до `DS_Y` (режим `proxy` настраивается индивидуально для каждой связи в графе).
   - **Результат:** все пользователи со всех подключённых серверов работают в **одной** сессии на `DS_Y`.

### 2.3. Сохранение и Revision-Aware Репликация (`Epoch` и `Rev`)
Пара `(epoch, revision)` образует монотонно возрастающий вектор версии документа: **`epoch`** отвечает за смену владельца (`Active Master`), а **`revision`** (`Rev`) — за сохранения содержимого файла внутри текущей эпохи.

1. **Начальное состояние (публикация):** `epoch = 1`, `revision = 1`, генерируется случайный `session_nonce`.
2. **Переключение `Rev` (`revision`) при сохранении:**
   - В `DS` включается `autoAssembly` (периодическое автосохранение, `status = 6`) и поддержка принудительного `forcesave` через Command Service (`POST /command`).
   - Обработчик callback на `active_master` (`Node Y`, `OnlyofficeService::handleCallback`) проверяет JWT-подпись от `DS_Y` и принимает сохранение только если текущий узел остаётся `active_master`.
   - При `status = 6` (`ForceSave` — `autoAssembly`, `AutoForceSaveJob` или кнопка в редакторе) и `status = 2` (`MustSave` — закрытие редактора последним пользователем) файл скачивается с DS, вычисляется `SHA-256`; если содержимое изменилось (`!hash_equals`), файл атомарно обновляется в Nextcloud Storage, а **`revision` увеличивается на `+1`**.
   - При `status = 6` значение `session_nonce` сохраняется (активная сессия совместного редактирования продолжается без разрыва); при `status = 2` дополнительно **ротируется `session_nonce`**, чтобы при следующем открытии сформировался новый `document.key`.
   - После обновления ставится задача в очередь репликации `mf_sync_queue` на все узлы-участники этого `resource_uid`. `handleCallback` отправляет задачи через `register_shutdown_function` после чистого возврата `{"error":0}` в DS (без преждевременного вывода / ошибок `headers already sent`).
   - Обработка очереди защищена `ILockingProvider`. Файлы **`> 4 МБ`** (`INLINE_TRANSFER_LIMIT_BYTES`) передаются потоково (`pull`) в `pull_temp_dir` (по умолчанию `<datadirectory>/mf-tmp`) с проверкой `disk_free_space()` и докачкой по HTTP **`Range` (`206`)** (до 3 попыток; безопасная обработка `416`). Локальные обновления **`> 16 МБ`** (`ASYNC_HASH_THRESHOLD_BYTES`) хэшируются в фоне без блокировки WebDAV PUT.
3. **Переключение `Epoch` (`epoch`) при смене Master:**
   - При переключении `Active Master` (автоматический failover, принудительный перехват в `FailoverService::promoteLocalToMaster` или **плавная ручная передача `handoff`** через `POST /api/v1/resources/{uid}/handoff`) новый лидер выставляет **`epoch = old_epoch + 1`** (текущий `revision` сохраняется), **ротирует `session_nonce`** (меняет `document.key`, изолируя старые сессии) и рассылает `master-announce` и актуальную реплику пирам. Реплики в состоянии `syncing` нельзя повысить до Master или передать им владение; противоречащие пакеты `master-announce` в той же эпохе отклоняются (`epoch_conflict`).
4. **Защита от отката и split-brain на ведомом узле (`Node X`):**
   - Принимает реплику **только если** `(incoming.epoch > local.epoch)` или `(incoming.epoch == local.epoch && incoming.revision > local.revision)`. Устаревшие пакеты отклоняются (`rejected_stale`).
   - Если `(incoming.epoch == local.epoch && incoming.revision == local.revision)`, но `SHA-256` различается — фиксируется `STATE_CONFLICT` и создаётся конфликт-копия без перезаписи.
5. Существующий внешний `rclone` может работать параллельно как холодный бэкап в отдельную резервную папку, не вмешиваясь в активные рабочие файлы Nextcloud.

### 2.4. Гибкий Failover, Read-Only Fallback и защита от Split-Brain
Для каждого ресурса задаётся `failover_policy`:
1. **`priority_quorum` (Рекомендуемый при связности 3+ узлов):**
   - Узлы-участники имеют приоритеты. Если текущий `Master` не отвечает (heartbeat / probe timeout), живые узлы проверяют кворум ($\lfloor K/2 \rfloor + 1$ из $K$ участников ресурса).
   - Узел с наивысшим приоритетом, набравший кворум, повышает `epoch = old_epoch + 1`, становится новым `active_master` и открывает документ на своём локальном `DS` с последней реплики.
   - Отрезанное меньшинство не может стать мастером и переходит в `Read-Only Fallback`.
2. **`priority_auto` (Максимальная доступность при нечётких/цепочечных связях):**
   - Старший доступный узел перехватывает `epoch + 1` без жёсткого кворума, если `Master` недоступен дольше порога $T_{failover}$. При возврате старого `Master` и обнаружении параллельных правок (две ветки в одной эпохе) включается защита от перезаписи — создаётся конфликт-копия.
3. **`manual_branch` (Автономная ветка):**
   - Автоматический перехват `Master` отключён. При падении `Master` остальные узлы переходят в `Read-Only Fallback`, пока пользователь или админ вручную не создаст отдельную автономную ветку (локальный форк для работы на локальном `DS`, который при восстановлении связи не перетирает основной файл, а сохраняется рядом для слияния).
4. **Механизм `Read-Only Fallback` (`OnlyofficeService::resolveSessionForUser`):**
   - Если `Master` недоступен и переключение не произошло (`manual_branch_required` или `no_quorum`), при наличии локальной реплики на узле формируется сессия `status = "readonly_fallback"` (`connection_mode = "local_readonly"`, `editorConfig.mode = "view"`, `document.permissions.edit = false`) с открытием локальной копии на локальном `DocumentServer`.
   - При возвращении `Master` в строй состояние ресурса автоматически возвращается из `readonly` в `synced`, а сессия снова открывается в режиме редактирования на `Active Master`.

### 2.5. Локальный ре-шаринг, удаление шар и синхронизация с Nextcloud Share
- Получив ресурс на ведомом узле (`Node-1` → `Node-2`), администратор `Node-2` может расшарить его локальным пользователям/группам этого сервера как через интерфейс `Mesh Federation`, так и через стандартный интерфейс Nextcloud Files (OCS Share API).
- Слушатель `NextcloudShareListener` (`ShareCreatedEvent` / `ShareDeletedEvent`) автоматически синхронизирует локальные шары федеративных файлов в `mf_shares` и распространяет изменения на `Active Master` и остальных участников (чтобы `Active Master` авторизовал сессию OnlyOffice для этих пользователей). `GroupMembershipListener` (`UserAddedEvent` / `UserRemovedEvent`) мгновенно обновляет `/Federation/` при изменении состава групп.
- Шары поддерживают права `R`/`R/W` и необязательный `expires_at`. `ReconcileSharesJob` (раз в 15 мин) удаляет просроченные шары, сверяет групповые шары и пересканирует отслеживаемые папки (`mf_folders`); `NodeCreatedEvent` автоматически публикует новые файлы в них, а `NodeWrittenEvent` рассылает обновления с `Origin`.
- Удаление шар поддерживается через UI `Mesh Federation` (колонка «Доступ (Шары)», `DELETE /api/v1/resources/{uid}/shares/{shareId}`), S2S `/s2s/v1/resources/{uid}/unshare` и через отзыв стандартной шары Nextcloud, с удалением файла из `/Federation/` получателя (если на узле-получателе не осталось других шар этого ресурса, локальная реплика и запись ресурса на этом узле также полностью удаляются). При неаутентифицированных S2S-удалениях `StorageService::deleteFileForUser()` разворачивает обёртку `Trashbin` (`getWrapperStorage()`), исключая ошибки `files_trashbin/versions`.
- Полное снятие документа с публикации поддерживается кнопкой «Удалить» в UI (`DELETE /api/v1/resources/{uid}` + S2S `/s2s/v1/resources/{uid}/delete`), а также автоматически при удалении исходного файла в Nextcloud Files (`NextcloudFileListener` на `BeforeNodeDeletedEvent`). При этом `StorageService::readContent` игнорирует файлы из `/files_trashbin/`, исключая открытие удалённых документов.

---

## 3. Безопасность S2S (Server-to-Server) взаимодействия
- Каждый узел при инициализации генерирует асимметричную пару ключей **Ed25519** (`sodium_crypto_sign_keypair`, встроено в PHP 7.2+/8.x). Ротация ключей (`POST /api/v1/node/key/rotate`) создаёт новую пару и рассылает подписанное уведомление `/s2s/v1/key-rotate` подключённым пирам.
- При добавлении связи между двумя узлами администраторы обмениваются `node_id`, URL и публичными ключами по `bootstrap_token`. Перевыпущенные токены имеют срок действия **1 час** (`bootstrap_token_expires_at`), а неудачные попытки рукопожатия ограничены (**10 ошибок за 300 сек → HTTP `429`**).
- Каждый S2S-запрос подписывается:
  - заголовки `X-MF-Node-Id`, `X-MF-Timestamp`, `X-MF-Nonce`, `X-MF-Signature` (подпись Ed25519 от `METHOD + PATH + TIMESTAMP + NONCE + SHA256(BODY)`);
  - защита от replay-атак через окно времени (±120 сек) и проверку `nonce` в таблице БД `oc_mf_nonces` (очищается **раз в час** вместе с ретеншном `mf_audit_log` в `SyncQueueJob`).
  - **Структурированная диагностика авторизации и `503` vs `403` (`v0.6.9`):** `CryptoService::verifyS2sSignatureWithReason()` различает `missing_headers`, `unknown_node`, `timestamp_format`, `timestamp_skew`, `bad_key_or_sig_encoding`, `bad_key_or_sig_length`, `signature_mismatch`, `replay_nonce` (`HTTP 403`) и `nonce_db_error` (`HTTP 503`). `/s2s/v1/health` и ответы об ошибках возвращают `server_time`, поэтому `probePeer()` (таймаут `8с` + 1 повтор при транспортном сбое) заранее предупреждает о расхождении часов `> ±15с`. Ошибки пишутся в кольцевой JSONL-лог `512 KiB` (`<datadirectory>/mf-s2s-debug.log`) через `S2sDebugService` и доступны администратору в API `/api/v1/debug`, `/api/v1/debug/toggle`, `/api/v1/debug/clear`.
- **Транзитная ретрансляция в частичном графе (`POST /s2s/v1/relay`):** при отсутствии прямой связи (или транспортном сбое) запросы идут через связанного промежуточного пира со **свежим nonce и timestamp** (исключает `replay_nonce` после таймаута прямой попытки при сохранении сквозной подписи Ed25519); разрешены только `/s2s/v1/health` и `/s2s/v1/resources/*` (без цепочек `/relay`), лимит — **3 хопа**.
- **Проверка JWT OnlyOffice:** при включённом JWT строго проверяется `alg = HS256` и claim `nbf` (not-before).

---

## 4. Схема базы данных (PostgreSQL / Nextcloud Migrations)
Префикс таблиц: `oc_mf_*` (миграция `Version0002Date20261226000000` добавляет `mf_shares.expires_at` и `mf_folders`):
1. `mf_nodes`: `id`, `node_uid` (UUID), `display_name`, `base_url`, `ds_public_url`, `ds_internal_url`, `public_key`, `is_local`, `status`, `last_seen_at`, `created_at` *(настройки JWT и TLS хранятся в `oc_appconfig`)*.
2. `mf_links`: `id`, `peer_node_uid`, `connection_mode` (`direct` | `proxy`), `proxy_path_prefix`, `allow_discovery` (bool), `allowed_groups` (JSON-текст), `latency_ms`, `status`, `updated_at`.
3. `mf_resources`: `id`, `resource_uid` (UUID), `owner_user`, `local_file_id`, `local_path`, `file_name`, `mime_type`, `origin_node_uid`, `active_master_uid`, `epoch` (bigint), `revision` (bigint), `session_nonce`, `content_hash`, `failover_mode`, `state` (`synced` | `editing` | `syncing` | `readonly` | `conflict` | `autonomous`), `updated_at`.
4. `mf_res_peers`: `id`, `resource_uid`, `node_uid`, `priority` (int), `synced_epoch`, `synced_revision`, `synced_hash`, `last_sync_at`.
5. `mf_shares`: `id`, `resource_uid`, `target_node_uid`, `principal_type` (`user` | `group`), `principal_id`, `permissions` (read/write/reshare/admin), `created_at`, `expires_at`.
6. `mf_sync_queue`: `id`, `resource_uid`, `target_node_uid`, `epoch`, `revision`, `attempts`, `next_retry_at`, `last_error`.
7. `mf_audit_log`: `id`, `resource_uid`, `event_type`, `actor_node_uid`, `actor_user`, `details_json`, `created_at`.
8. `mf_nonces`: `id`, `node_uid`, `nonce`, `expires_at` (уникальный индекс `(node_uid, nonce)` для защиты S2S от replay-атак).
9. `mf_folders`: `id`, `folder_uid`, `owner_user`, `local_path`, `failover_mode`, `target_shares_json`, `last_scan_at`, `created_at` (отслеживаемые папки Mesh Folder Sync).

---

## 5. Реализованные этапы в `/code` (актуально на `0.6.9`)
- **Этап 1:** Каркас Nextcloud-приложения (`code/mesh_federation`) + локальный многоузловой стенд на Docker (`code/dev-cluster`: $N$ узлов Nextcloud + PostgreSQL + Redis + OnlyOffice DS + Nginx) и скрипт развёртывания ВМ в VirtualBox (`code/dev-cluster/vm/provision_vm.py`).
- **Этап 2:** Криптография S2S (Ed25519), реестр узлов и произвольных связей (`mf_nodes`, `mf_links`), CLI (`occ mesh:*`), Admin UI и автоматизация Nginx (`mf-nginx-apply`, `install-nginx-helper.sh`, `mf-elevate.py`, `occ mesh:nginx:apply`).
- **Этап 3:** Реестр федеративных ресурсов (`mf_resources`), гранулярный шаринг с синхронизацией стандартных шар Nextcloud (`NextcloudShareListener`), удаление шар и ресурсов (`BeforeNodeDeletedEvent`) и репликация с защитой от отката (`epoch`/`revision`/`sha256`).
- **Этап 4:** Интеграция с OnlyOffice (`document.key`, делегированное открытие на `Master DS`, режимы `proxy`/`direct`, callback `status 2/6`, Command Service `forcesave`, статусная панель редактора для админов и обычных пользователей).
- **Этап 5:** Движок Failover (healthcheck, кворум/приоритеты, `readonly_fallback`, смена `epoch`, автономные ветки и разрешение конфликтов) + автоматизированные интеграционные и сценарные тесты (`test_mesh_federation.py`, `test_scenarios.py`).

---

## Связанные заметки
- [[user-guide]]
- [[deployment-and-testing]]
- [[nextcloud-ubuntu-22.04-setup]]
- [[nextcloud-federation-analysis]]
- [[onlyoffice-federation-problem-analysis]]
