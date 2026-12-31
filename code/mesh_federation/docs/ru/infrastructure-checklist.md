---
created: 2026-12-02
updated: 2026-12-31
status: done
tags: [federation, infrastructure, checklist, chrony, nginx, php-fpm, postgresql, onlyoffice, nextcloud]
---

# Чеклист настройки и проверки продакшена для `Mesh Federation`

> [!NOTE] Назначение документа
> Единая самодостаточная инструкция с готовыми командами для **`mesh_federation 0.6.9`**, разделённая на три уровня:
> 1. **Виртуальная машина с Nextcloud** (Ubuntu, `chrony`, сеть/прокси, Nginx, PHP-FPM, PostgreSQL, Redis)
> 2. **Сам Nextcloud и модуль** (`config.php`, `ca.crt`, защита от брутфорса `429`, `cron`, обновление и встроенная S2S-диагностика)
> 3. **Виртуальная машина OnlyOffice DocumentServer** (Ubuntu 22.04 + Docker, `chrony`, TLS/`ca.crt`, JWT, `autoAssembly`, обратная связь к Nextcloud)
>
> Позволяет администраторам площадок самостоятельно настроить стенд и найти причину `403`, `429`, `499`, `502`, `503`, `504` или «мигания» узлов `online` ↔ `offline`.

---

## 1. Виртуальная машина с Nextcloud (Ubuntu)

Целевой стек: **Ubuntu**, нативно установленные **Nextcloud 31**, **PHP 8.2/8.3 (PHP-FPM)**, **PostgreSQL 14+**, **Nginx**, **Redis** и **`chrony`**.

### 1.1. Синхронизация времени через `chrony` (критически важно!)
S2S-подписи (`Ed25519`) отклоняют запросы при расхождении часов более **`±120с`** (`timestamp_skew`, HTTP `403`), а начиная с `0.6.9` модуль заранее предупреждает о дрейфе **`> ±15с`**. При рассинхроне также ломаются JWT-токены OnlyOffice (`iat` / `nbf` / `exp`).

1. Настройте **`chrony`** на **всех** ВМ Nextcloud и OnlyOffice DS на один внутренний NTP-сервер:
   ```bash
   # Для закрытого контура — укажите внутренний NTP-сервер (работает на Ubuntu 20.04/22.04/24.04):
   sudo sed -i 's/^\(pool\|server\) .*/# &/' /etc/chrony/chrony.conf
   echo "server ntp.corp.local iburst" | sudo tee -a /etc/chrony/chrony.conf
   grep -q '^makestep ' /etc/chrony/chrony.conf || echo "makestep 1.0 3" | sudo tee -a /etc/chrony/chrony.conf
   sudo systemctl enable --now chrony
   sudo systemctl restart chrony
   ```
   *(Если в `/etc/chrony/sources.d/*.sources` прописаны внешние пулы, закомментируйте или удалите их тоже, чтобы `chrony` использовал только внутренний NTP.)*
2. **Отключите параллельную синхронизацию часов от гипервизора** (VMware Tools / Hyper-V Time Sync / QEMU Guest Agent), чтобы две службы не перетягивали время друг у друга.
3. Проверьте статус на **каждой** ВМ одновременно:
   ```bash
   timedatectl status
   chronyc tracking
   chronyc sources -v
   date -u +%s
   ```
   - **Критерий нормы:** `System clock synchronized: yes`, в `chronyc sources -v` напротив вашего NTP стоит `^*`, а `date -u +%s` между всеми ВМ отличается не более чем на **`1–2` секунды**.
   - Если часы сильно убежали при первичной настройке, выполните разовый шаг:
     ```bash
     sudo chronyc makestep
     ```

### 1.2. Split-DNS, файрвол и MTU на VPN
Каждая ВМ должна быстро разрешать имена **всех** остальных ВМ Nextcloud и OnlyOffice DS без подвисаний на недоступный IPv6 (`AAAA`, +2–3с задержки на запрос).

```bash
# Проверка DNS (все имена должны сразу отдавать нужные внутренние/шлюзовые IP)
getent hosts nc1.corp.local ds1.corp.local nc2.corp.local ds2.corp.local

# Ручной тест S2S с Node-1 на Node-2 (ожидается быстрый HTTP 403 JSON за < 0.3s)
curl -sk -o /tmp/mf_health.out \
  -w "code=%{http_code} connect=%{time_connect}s total=%{time_total}s\n" \
  https://nc2.corp.local/index.php/apps/mesh_federation/s2s/v1/health
cat /tmp/mf_health.out; echo

# Проверка MTU через VPN/IPsec (чтобы мелкие health проходили не при зависании крупных POST)
ping -M do -s 1400 -c 3 nc2.corp.local
```
- **Открытые порты:**
  - Двусторонний TCP **`443`** между всеми ВМ Nextcloud (S2S API).
  - TCP **`8080`** / **`443`** от каждой ВМ Nextcloud к своей ВМ OnlyOffice DS (и к DS пиров при режиме `proxy`).
  - От ПК пользователей → свой Nextcloud TCP **`443`** (и к DS пиров, только если выбран режим `direct`).
- **Критерий нормы:** `curl` возвращает JSON `{"error":"Invalid S2S signature","reason":"missing_headers",...}` с `code=403` за `< 0.3s` (а **не** HTML-страницу `403` от Nginx/WAF, не `502`/`504` и не таймаут).

### 1.3. Лимиты ОС, диск и уникальность клонированных ВМ
```bash
ulimit -n          # Цель: 65536 для Nginx / PHP-FPM / DS
free -h
nproc
df -h /var/www/nextcloud/data /tmp
```
- Свободное место в `pull_temp_dir` (по умолчанию `<datadirectory>/mf-tmp`) должно быть не меньше **`1.1×`** размера самого крупного реплицируемого файла (например, `>= 6 ГБ` для архивов 5 ГБ). Не размещайте его на маленьком `tmpfs` `/tmp`.
- **После клонирования ВМ** всегда переинициализируйте локальный узел (`node_uid` и ключ Ed25519 обязаны быть **уникальными** на каждом сервере — дубликат вызывает плавающий `403 signature_mismatch`).

### 1.4. Установка корпоративного корневого `ca.crt` на ОС
```bash
sudo cp ca.crt /usr/local/share/ca-certificates/corp-ca.crt
sudo update-ca-certificates
# Проверка доверия без -k:
curl -sI https://nc2.corp.local/status.php | head -n 1
```
*(Также импортируйте `ca.crt` в сам Nextcloud — п. 2.2, в контейнер OnlyOffice DS — п. 3.3 и на ПК пользователей для режима `direct` по HTTPS.)*

### 1.5. Внешний Reverse Proxy / шлюз (pfSense / HAProxy / внешний Nginx)
> [!WARNING] Типичная причина падений на проде
> Если перед Nextcloud стоит прокси, который ходит по **`HTTP/1.0`** и **не передаёт реальный IP** (`X-Forwarded-For` / `X-Real-IP`), возникают сразу две серьёзные проблемы:
> 1. Тысячи ошибок `SSL_read unexpected eof` и обрыв соединений без keepalive.
> 2. **Все** пользователи и **все** удалённые серверы Nextcloud приходят с **одного IP прокси** — несколько неверных паролей пользователей включают защиту от брутфорса Nextcloud (**HTTP `429`**) и тормозят (до ~25с на запрос!) **весь S2S-трафик всех пиров** за этим прокси → `499` и мигание `online` ↔ `offline`.

На внешнем прокси / балансировщике обязательно:
- Включить **`HTTP/1.1`** + upstream keepalive (не `HTTP/1.0`).
- Передавать заголовки: `Host`, `X-Forwarded-For`, `X-Real-IP`, `X-Forwarded-Proto: https`, `X-Forwarded-Host`.
- **НЕ вырезать** заголовки `X-MF-Node-Id`, `X-MF-Timestamp`, `X-MF-Nonce`, `X-MF-Signature` (иначе будет `403 missing_headers`).
- **НЕ переписывать** путь `/index.php/apps/mesh_federation/s2s/v1/...` и не допускать двойных слэшей `//index.php` (иначе `403 signature_mismatch`).
- Исключить `/index.php/apps/mesh_federation/s2s/` из кеша, WAF/ModSecurity и жёсткого `limit_req`; добавить IP пиров в whitelist Fail2ban.
- Для WebSocket OnlyOffice: пробросить `Upgrade: websocket` и `Connection: Upgrade`, таймауты туннеля/бэкенда — не ниже **`3600s`**.

### 1.6. Локальный Nginx на ВМ Nextcloud
1. Включите восстановление реального IP за прокси (подставьте IP своего прокси вместо `10.0.0.10`), лимит загрузки и `worker_connections`:
   ```nginx
   # Внутри http{} или server{} vhost Nextcloud:
   set_real_ip_from 10.0.0.10;
   real_ip_header X-Forwarded-For;
   real_ip_recursive on;

   client_max_body_size 10G;
   ```
   Проверьте `/etc/nginx/nginx.conf`:
   ```bash
   grep -n 'worker_connections' /etc/nginx/nginx.conf   # Цель: 4096 или выше
   ```
2. Проверьте подключение конфига `Mesh Federation` (`mf-maps.conf` в `http{}`, `mf-locations.inc` — строго **внутри HTTPS-блока `server{}`**, а не в редиректе порта 80):
   ```bash
   sudo -u www-data php /var/www/nextcloud/occ mesh:nginx:config
   ls -l /etc/nginx/conf.d/mf-maps.conf /etc/nginx/conf.d/mf-locations.inc
   sudo grep -Rn 'mf-locations.inc' /etc/nginx/sites-enabled/ /etc/nginx/conf.d/
   sudo nginx -t
   ```
   - При использовании корпоративного `ca.crt` и выключенном `allow_insecure_tls` задайте `proxy_ssl_ca_path` (`--proxy-ssl-ca`), чтобы Nginx включал `proxy_ssl_verify on;`.
   - Проверьте прокси до каждого пира DS:
     ```bash
     curl -s https://nc1.corp.local/mf-ds-proxy/<NODE2_UID>/healthcheck
     # Ожидается: true (HTTP 200)
     ```
   - Помощник `mf-nginx-apply` отклоняет симлинки и хранит последние **20** бэкапов в `/var/backups/mf-nginx/`.

### 1.7. PHP-FPM и OPcache
При нехватке воркеров PHP-FPM запросы встают в очередь → появляются `upstream timed out`, `504`, `499`, падение `php-fpm.sock` (`502`) и ложные голосования `failover-vote`.

```bash
# Проверить текущие лимиты и размер пула
php -i | grep -E "opcache\.enable|memory_limit|max_execution_time"
grep -E "^(pm |pm\.|request_terminate_timeout)" /etc/php/*/fpm/pool.d/www.conf
```
Рекомендации для `/etc/php/8.2/fpm/pool.d/www.conf` (или `8.3`; подбирайте `pm.max_children` по RAM — ~100–150 МБ на воркер):
```ini
pm = dynamic
pm.max_children = 40          ; 40–80+ под активную площадку / 8–16 ГБ RAM
pm.start_servers = 10
pm.min_spare_servers = 8
pm.max_spare_servers = 20
pm.max_requests = 1000
request_terminate_timeout = 3600s
```
Проверка и перезагрузка:
```bash
sudo php-fpm8.2 -t            # или php-fpm8.3 -t
sudo systemctl reload php8.2-fpm
```
> [!IMPORTANT] Всегда перезагружайте PHP-FPM после обновления `mesh_federation`
> При включённом OPcache команды `occ` сразу работают на новом коде, а HTTP-запросы могут продолжать исполнять старый кешированный байткод до `sudo systemctl reload php8.2-fpm` (или `php8.3-fpm`).

### 1.8. PostgreSQL 14+ и Redis
```bash
# Проверить max_connections (цель >= 150–200 с запасом под PHP-FPM и cron)
sudo -u postgres psql -c "SHOW max_connections;"
sudo -u postgres psql -c "SELECT state, count(*) FROM pg_stat_activity GROUP BY state;"

# Проверить журнал PostgreSQL на нехватку соединений и deadlock
sudo grep -iE 'too many clients|deadlock|lock timeout|fatal' \
  /var/log/postgresql/postgresql-*.log | tail -n 25

# Проверить Redis
redis-cli ping   # Ожидается: PONG
```
Если `max_connections` мал (по умолчанию `100`), увеличьте его в `/etc/postgresql/*/main/postgresql.conf` (`max_connections = 200`) и перезапустите PostgreSQL в технологическое окно.

---

## 2. Сам Nextcloud и модуль `mesh_federation` (`v0.6.9`)

### 2.1. Обязательные параметры `config.php`
Запустите встроенную проверку:
```bash
sudo -u www-data php /var/www/nextcloud/occ mesh:config:check --offline
```
Проверьте в `/var/www/nextcloud/config/config.php` на **каждом** узле:
```php
// Обязательно для S2S на приватные IP (10.x / 172.16.x / 192.168.x):
'allow_local_remote_servers' => true,
// Обязательно в закрытом контуре (убирает таймауты в интернет):
'has_internet_connection' => false,
// Точные домены из Base URL (без завершающего слэша и подпапки):
'trusted_domains' => [
    0 => 'nc1.corp.local',
],
// IP внешнего reverse proxy / балансировщика (критично для реальных IP и защиты от 429):
'trusted_proxies' => ['10.0.0.10'],
'overwriteprotocol' => 'https',
'overwrite.cli.url' => 'https://nc1.corp.local',

// APCu + Redis резко снижают нагрузку на PostgreSQL и ускоряют ответы S2S:
'memcache.local' => '\OC\Memcache\APCu',
'memcache.distributed' => '\OC\Memcache\Redis',
'memcache.locking' => '\OC\Memcache\Redis',
'redis' => [
    'host' => '127.0.0.1',
    'port' => 6379,
],

// Отключаем тяжёлую генерацию превью xlsx/office (на проде вызывала шторм 504 в PHP-FPM):
'enable_previews' => true,
'enabledPreviewProviders' => [
    'OC\Preview\PNG',
    'OC\Preview\JPEG',
    'OC\Preview\GIF',
    'OC\Preview\BMP',
    'OC\Preview\TXT',
    'OC\Preview\MarkDown',
],
```
*(Во время реальной тренировки генерация превью `xlsx -> jpeg` через OnlyOffice `/converter` дала 53 ошибки `504` и положила PHP-FPM — не включайте офисные провайдеры превью на высоконагруженных узлах.)*

### 2.2. Импорт корневого `ca.crt` в Nextcloud
```bash
sudo -u www-data php /var/www/nextcloud/occ security:certificates:import \
  /usr/local/share/ca-certificates/corp-ca.crt
sudo -u www-data php /var/www/nextcloud/occ security:certificates
```
*(Если `ca.crt` корректно установлен на ОС, в Nextcloud и в контейнере DS, галочку **«Разрешить самоподписанные HTTPS-сертификаты»** оставляйте выключенной.)*

### 2.3. Защита от брутфорса и устранение `HTTP 429`
Если прокси (например, `10.0.0.10`) успел попасть под блокировку после неверных паролей пользователей, Nextcloud замедляет **все** запросы с этого IP (включая S2S-проверки пиров!).

```bash
# Посмотреть текущие записи блокировок
sudo -u postgres psql -d nextcloud -c "
  SELECT id, ip, occurred, subnet, action
  FROM oc_bruteforce_attempts
  ORDER BY occurred DESC
  LIMIT 20;
"

# Сбросить накопленный троттлинг для IP прокси / пира
sudo -u www-data php /var/www/nextcloud/occ security:bruteforce:reset 10.0.0.10

# При необходимости — включить белый список подсетей (только после настройки trusted_proxies!)
sudo -u www-data php /var/www/nextcloud/occ app:enable bruteforcesettings
```
После включения `bruteforcesettings` зайдите в **Настройки администратора → Безопасность → Белый список IP для защиты от перебора** и добавьте внутренние IP/подсети пиров (при уже работающих `trusted_proxies` и `set_real_ip_from`).

### 2.4. Системный Cron (`cron.php`)
Фоновые задачи (`HealthCheckJob` раз в 2 мин, `SyncQueueJob` раз в 1 мин включая ежечасную очистку `mf_nonces`/`mf_audit_log`, `AutoForceSaveJob` раз в 3 мин, `ReconcileSharesJob` раз в 15 мин) должны работать строго в режиме **Cron** (не `AJAX`):

```bash
sudo crontab -u www-data -l
# Если записи нет — добавить и переключить режим:
(sudo crontab -u www-data -l 2>/dev/null; echo '*/5 * * * * php -f /var/www/nextcloud/cron.php') | sudo crontab -u www-data -
sudo -u www-data php /var/www/nextcloud/occ background:cron

# Проверить, что cron реально отрабатывает (возраст lastcron < 300–600 сек)
sudo -u www-data php /var/www/nextcloud/occ config:app:get core lastcron
```

### 2.5. Установка / обновление `mesh_federation` до `v0.6.9`
```bash
sudo tar -xzf mesh_federation-0.6.9.tar.gz -C /var/www/nextcloud/custom_apps/
sudo chown -R www-data:www-data /var/www/nextcloud/custom_apps/mesh_federation
sudo -u www-data php /var/www/nextcloud/occ app:enable mesh_federation
sudo -u www-data php /var/www/nextcloud/occ upgrade
# ОБЯЗАТЕЛЬНО: сбросить OPcache в PHP-FPM
sudo systemctl reload php8.2-fpm   # или php8.3-fpm
sudo -u www-data php /var/www/nextcloud/occ app:list | grep mesh_federation
```
*(Если ранее модуль стоял в `/var/www/nextcloud/apps/`, распаковывайте туда же, чтобы не осталось двух разных версий одновременно.)*

### 2.6. Встроенная S2S-диагностика (`v0.6.9`), CLI и разбор логов
1. **В веб-интерфейсе (самый быстрый способ):** откройте **Mesh Federation → Узлы и связи**:
   - Под статусом пира в таблице **«Подключённые узлы»** при сбое или дрейфе часов появится кликабельный бейдж (например, `HTTP 403 · timestamp_skew`, `HTTP 503 · nonce_db_error`, `timeout`, `рассинхрон +42s`).
   - Внизу вкладки — карточка **«Диагностика и Debug-лог S2S»**:
     - Все ошибки (`HTTP >= 400`, сетевые `NET`) и дрейф часов (`> 15с`) пишутся **всегда** в `<datadirectory>/mf-s2s-debug.log` (кольцевой лог `512 KiB`, работает даже при сбое PostgreSQL).
     - Переключатель **«Подробный S2S Debug»** включает запись и успешных `200 OK` запросов на время разбора проблемы.
     - Кнопка **«Копировать отчёт»** копирует очищенный JSON (без приватных ключей, JWT-секретов, bootstrap-токенов и полных подписей).
2. **Статус из CLI и метрики:**
   ```bash
   sudo -u www-data php /var/www/nextcloud/occ mesh:status --json
   # Метрики для Prometheus/Zabbix (сессия админа):
   # GET /index.php/apps/mesh_federation/api/v1/metrics?format=prometheus
   ```
3. **Проверка уникальности `node_uid` и совпадения ключей `public_key` в PostgreSQL:**
   ```bash
   sudo -u postgres psql -d nextcloud -c "
     SELECT display_name, node_uid, is_local, status,
            left(public_key, 24) AS pub_prefix, base_url
     FROM oc_mf_nodes
     ORDER BY is_local DESC, display_name;
   "
   ```
   - У каждого узла должен быть **свой** `node_uid`.
   - `pub_prefix` для `Node-2` на `Node-1` должен совпадать с локальным `Node-2` (`is_local = t`).
   - `base_url` — без слэша на конце и без поддиректории.
4. **Команды просмотра логов:**
   ```bash
   # Кольцевой debug-лог Mesh Federation (v0.6.9+)
   sudo tail -n 30 /var/www/nextcloud/data/mf-s2s-debug.log

   # Логи Nginx (403, 429, 499, 502, 503, 504)
   sudo grep -E 's2s/v1/' /var/log/nginx/access.log | tail -n 40
   sudo grep -E '" (403|429|499|502|503|504) ' /var/log/nginx/access.log | tail -n 40
   sudo grep -iE 'mesh_federation|timed out|failed|unexpected eof|fpm\.sock' \
     /var/log/nginx/error.log | tail -n 30

   # Лог приложения Nextcloud
   sudo grep -iE 'mesh_federation|PDOException|deadlock|too many|Could not resolve' \
     /var/www/nextcloud/data/nextcloud.log | tail -n 30
   ```
5. **Расшифровка кодов причин (`Reason`):**

| Код | HTTP | Что означает и что сделать |
| --- | --- | --- |
| `missing_headers` | `403` | Внешний прокси вырезал заголовок `X-MF-*` (см. колонку `Детали`). |
| `unknown_node` | `403` | `node_uid` отправителя не найден локально — выполните Handshake повторно. |
| `timestamp_skew` | `403` | Расхождение часов `> ±120с` — проверьте `chronyc tracking` и отключите синк гипервизора. |
| `clock_drift` | `200` | Предупреждение (`> ±15с`) — поправьте `chrony` заранее до достижения `±120с`. |
| `signature_mismatch` | `403` | Не совпадает `public_key`, прокси переписал путь URI или изменилось тело запроса. |
| `replay_nonce` | `403` | Повторный `X-MF-Nonce` за 180с (для `sendViaRelay()` исправлено в `0.6.9`). |
| `nonce_db_error` | `503` | Ошибка PostgreSQL при записи nonce — проверьте соединения/блокировки/диск. |
| `timeout` / `connection_reset` | `NET` | PHP-FPM/Nginx пира не успел ответить или оборвал TLS (проверьте `pm.max_children` и `HTTP/1.1` keepalive). |
| `tls_error` | `NET` | Проблема сертификата — установите `ca.crt` или проверьте SAN домена. |
| `dns_error` / `connect_refused` | `NET` | Ошибка Split-DNS или закрытый порт / файрвол. |

---

## 3. Виртуальная машина OnlyOffice DocumentServer (Ubuntu 22.04 + Docker)

OnlyOffice DocumentServer вынесен на **отдельную ВМ Ubuntu 22.04 с Docker**.

### 3.1. Синхронизация времени через `chrony` (хост и контейнер)
Примените ту же конфигурацию `chrony` из п. 1.1 на ВМ DS и убедитесь, что часы хоста **и контейнера** совпадают с ВМ Nextcloud (`< 1–2с`):

```bash
timedatectl status
chronyc tracking
chronyc sources -v
echo "host=$(date -u +%s)"
echo "ds=$(docker exec onlyoffice-documentserver date -u +%s)"
```
*(Подставьте фактическое имя контейнера из `docker ps --format '{{.Names}}'`. Рассинхрон часов DS вызывает ошибки JWT `Cannot handle token with iat prior to ...`.)*

### 3.2. Разделение ВМ, ресурсы и лимиты
- В настройках `mesh_federation` поле **`--ds-internal-url`** должно указывать на **сетевой адрес ВМ DS** (например, `http://ds1-vm.corp.local:8080`), **не** на `127.0.0.1`.
- Рекомендуемые ресурсы под **~300 одновременных редакторов** в одной таблице: **8–16+ ГБ RAM**, **4–8+ vCPU**, `NODE_OPTIONS="--max-old-space-size=8192"`, `ulimit` `nofile=65536:65536`.
- Проверка состояния контейнера:
  ```bash
  docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
  docker stats --no-stream
  ```

### 3.3. Корневой `ca.crt` и сертификаты в контейнере DS
- Пробросьте внутрь контейнера сгенерированные TLS-сертификат/ключ **и** корневой **`ca.crt`** (в том числе в хранилище доверенных сертификатов ОС внутри контейнера, чтобы Node/DS доверял HTTPS-соединению с Nextcloud без `NODE_TLS_REJECT_UNAUTHORIZED=0`).
- Проверка доступности DS с **ВМ Nextcloud**:
  ```bash
  curl -sS https://ds1.corp.local/healthcheck     # Ожидается: true
  curl -sS http://ds1-vm.corp.local:8080/healthcheck
  ```

### 3.4. Проверка `local-production-linux.json` (`JWT`, `autoAssembly`, приватные IP)
```bash
docker exec onlyoffice-documentserver cat /etc/onlyoffice/documentserver/local-production-linux.json
```
Убедитесь, что:
1. **Режим JWT совпадает с `mesh_federation`:**
   - либо включён на обеих сторонах с **одинаковым секретом** (`--ds-jwt-enabled=1`);
   - либо выключен на обеих сторонах (`--ds-jwt-enabled=0`).
2. **Включён `autoAssembly`** (периодическое автосохранение `status = 6`):
   ```json
   "autoAssembly": { "enable": true, "interval": "2m", "step": "1m" }
   ```
3. **Разрешены приватные IP** (обязательно для локального/закрытого Nextcloud):
   ```json
   "services": {
     "CoAuthoring": {
       "request-filtering-agent": {
         "allowPrivateIPAddress": true,
         "allowMetaIPAddress": true
       }
     }
   }
   ```
   *(После правки перезапустите службы DS: `docker exec onlyoffice-documentserver supervisorctl restart all`.)*

### 3.5. Обратная связь (контейнер DS → ВМ Nextcloud) и логи DS
Контейнер DS **обязан** достучаться до `base_url` своего Nextcloud (скачивание по `/onlyoffice/download/...` и отправка callback на `/onlyoffice/callback/...`):
```bash
# Тест сети, DNS и TLS прямо изнутри контейнера DS к локальному Nextcloud
docker exec onlyoffice-documentserver curl -sI -m 5 \
  https://nc1.corp.local/index.php/apps/mesh_federation/s2s/v1/health | head -n 5

# Проверка логов DS (таймауты converter, ошибки callback и JWT)
docker exec onlyoffice-documentserver tail -n 30 /var/log/onlyoffice/documentserver/docservice/out.log
docker exec onlyoffice-documentserver tail -n 30 /var/log/onlyoffice/documentserver/converter/out.log
docker exec onlyoffice-documentserver tail -n 30 /var/log/onlyoffice/documentserver/nginx.error.log
```
- **Критерий нормы:** `curl` из контейнера получает быстрый ответ (`HTTP 403` JSON без подписи подтверждает, что сеть, DNS и TLS работают), а в логах DS нет ошибок `JWT iat`, `ECONNREFUSED` или `ETIMEDOUT`.

---

## 4. Финальная сквозная проверка модуля (`mesh_federation`)

1. **Все пиры `online` без предупреждений о часах:** проверьте `occ mesh:status --json` и карточку **Узлы и связи → Диагностика и Debug-лог S2S** на каждом сервере.
2. **Разграничение прав:** обычный пользователь **не видит** иконку `Mesh Federation` в верхнем меню и получает `403` на `/apps/mesh_federation/`.
3. **Совместное редактирование и репликация:** опубликуйте тестовую `.xlsx` на Node-1, расшарьте группе на Node-2..N, убедитесь в появлении папки **`Federation`**, откройте с 2+ серверов одновременно, проверьте курсоры, закройте или нажмите ForceSave и проверьте рост и совпадение `Rev` на всех узлах.
4. **Проверка обрыва сети (по выбранной политике):** при `manual_branch` временно разорвите связь с Master → пиры уходят в readonly без захвата роли → верните связь → совместная сессия продолжается.

---

## Связанные заметки
- [[user-guide]] — веб-интерфейс, Discovery и раздел 8.5 про Debug-лог.
- [[deployment-and-testing]] — установка на Ubuntu, Docker-стенд и работа с внутренним CA.
- [[architecture-spec]] — архитектура, схема БД и S2S-протокол.
