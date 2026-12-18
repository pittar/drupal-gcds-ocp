# Drupal 11 + GCDS Setup Log (OpenShift Dev Spaces 3.32)

This document tracks the process, architectural decisions, commands, issues encountered, fixes applied, and containerization notes for getting **Drupal 11** with the **Government of Canada Design System (GCDS)** theme running in OpenShift Dev Spaces 3.32 alongside the MariaDB 10.11 sidecar.

---

## 1. Environment Discovery

Verified the Dev Spaces workspace (`registry.redhat.io/devspaces/udi-rhel9:3.32.1` + `registry.redhat.io/rhel9/mariadb-1011:latest` sidecar from `.devfile.yaml`):

| Component | Version / Details | Notes |
| --- | --- | --- |
| User / Permissions | `uid=1000(user)`, `gid=1000(user)`, groups `0(root),10(wheel)` | Non-root container environment (matches OpenShift `restricted-v2` SCC patterns) |
| PHP | `8.3.37` (CLI + `/usr/sbin/php-fpm`) | Required Drupal extensions already present (`pdo_mysql`, `gd`, `mbstring`, `xml`, `dom`, `curl`, `intl`, `openssl`, `opcache`, `fileinfo`, `ctype`, `tokenizer`, `zlib`, `SimpleXML`) |
| Web Server | Apache `httpd 2.4.62` (`/usr/sbin/httpd`) | Modules available in `/usr/lib64/httpd/modules/` (`mod_mpm_event`, `mod_proxy_fcgi`, `mod_rewrite`, `mod_headers`, `mod_expires`, `mod_deflate`, etc.) |
| Database | MariaDB `10.11.19` | Reachable on `127.0.0.1:3306` via `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` env vars (`mysql`/`mariadb` CLI client not installed in the web container; connectivity verified via PHP PDO) |
| Composer | Not preinstalled | Installed Composer `2.11.4` to `/home/user/.local/bin/composer` (on `$PATH` and persistent `/home/user` storage) |
| Dev Spaces Endpoint | `http-drupal` -> port `8080` (`public`) | Routed through OpenShift Route / Che gateway over HTTPS (`X-Forwarded-*` headers) |

---

## 2. Version Selection & Compatibility

- **Drupal Core**: `drupal/recommended-project:^11` (`11.5.1`).
  - *Why Drupal 11.5 instead of Drupal 12*: Drupal `12.0.x` requires PHP `>=8.5.0`, whereas the UDI RHEL 9 image ships PHP `8.3.37`, and GCDS targets Drupal `^10.3 || ^11.0`. Drupal `11.5.1` requires PHP `>=8.3.0`.
- **GCDS Theme**: `drupal/gcds:^1.0` (`1.0.2`), the latest stable release covered by the Drupal Security Team (`core_version_requirement: ^10.3 || ^11.0`).
  - Automatically pulled dependencies: `drupal/twig_tools` (`2.1.0`) and `drupal/twig_tweak` (`3.4.2`).
  - Loads GCDS Web Components and CSS from the official CDN (`cdn.design-system.canada.ca`).
- **Drush**: `drush/drush` (`13.8.1`) for CLI site installation, module/theme management, cache rebuilds, and configuration export.

---

## 3. Step-by-Step Process

### Step 1: Install Composer
Downloaded and verified the Composer installer checksum against `https://composer.github.io/installer.sig`, then installed `composer` (`2.11.4`) to `/home/user/.local/bin/composer`.

### Step 2: Scaffold Drupal 11 Project
Because the repository root already contained `.git/`, `.devfile.yaml`, `.devfile.old`, and `README.md`, `composer create-project --no-install` was run in `/tmp/opencode/drupal-scaffold`, and `composer.json` + `composer.lock` were copied into the repository root before running `composer install`:

```bash
composer create-project drupal/recommended-project:^11 /tmp/opencode/drupal-scaffold --no-install --no-interaction
cp /tmp/opencode/drupal-scaffold/composer.json /tmp/opencode/drupal-scaffold/composer.lock .
rm -rf /tmp/opencode/drupal-scaffold
composer install --no-interaction
```

### Step 3: Require GCDS Theme and Drush
```bash
composer require 'drupal/gcds:^1.0' 'drush/drush' --no-interaction
```

### Step 4: Configure Container-Ready Project Files
Created/updated files designed to work both in Dev Spaces today and in a future OpenShift container image:

- `.gitignore` — Ignores Composer-managed `vendor/`, `web/core/`, `web/modules/contrib/`, `web/themes/contrib/`, Drupal scaffold files, and `web/sites/default/files/`, while keeping `composer.json`, `composer.lock`, `web/sites/default/settings.php`, `config/sync/`, `server/`, and `scripts/` in Git.
- `config/sync/` — External config sync directory for repeatable configuration-as-code deployments.
- `web/sites/default/settings.php` — Copied from `default.settings.php` and appended an environment-driven configuration block:
  - Reads `DB_HOST`, `DB_PORT` (default `3306`), `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PREFIX` from `getenv()`.
  - Sets MariaDB `isolation_level` to `READ COMMITTED` via `init_commands`.
  - Reads `DRUPAL_HASH_SALT` from environment (with a dev fallback; override with an OpenShift `Secret` in production).
  - Configures `config_sync_directory` (`../config/sync`) and `file_temp_path` (`/tmp`).
  - Enables `reverse_proxy` and `X-Forwarded-*` trusted headers for Dev Spaces / OpenShift Routes (disable with `DRUPAL_REVERSE_PROXY=0`).
  - Reads `trusted_host_patterns` from `DRUPAL_TRUSTED_HOSTS` (comma-separated regexes), defaulting to `localhost`, `127.0.0.1`, and `*.apps.*` OpenShift route hostnames.

### Step 5: Install Drupal & Enable GCDS
```bash
./vendor/bin/drush site:install standard \
  --site-name="Drupal GCDS" \
  --account-name=admin \
  --account-pass=admin \
  --account-mail=admin@example.com \
  --yes

./vendor/bin/drush pm:install twig_tools twig_tweak --yes
./vendor/bin/drush theme:install gcds --yes
./vendor/bin/drush config:set system.theme default gcds --yes
./vendor/bin/drush cache:rebuild
```

> **Note**: Dev admin credentials are `admin` / `admin` for local workspace testing only. Change or rotate these before any shared or production deployment.

### Step 6: Configure Non-Root Apache `httpd` + `php-fpm` (Port 8080)
Rather than using PHP's single-threaded built-in server, configured real **Apache 2.4 (`mpm_event`) + PHP-FPM** running as non-root on port `8080` so the local runtime closely mirrors a RHEL 9 / UBI 9 OpenShift container image:

- `server/httpd.conf` — Non-root Apache config listening on `0.0.0.0:8080`, `AllowOverride All` for Drupal's `web/.htaccess` (clean URLs, security headers, gzip/brotli asset handling), proxying `.php` to `/tmp/drupal-php-fpm.sock`, PID/mutex under `/tmp`, configurable docroot (`${DRUPAL_DOCROOT}`) and log targets (`${HTTPD_ERROR_LOG}`, `${HTTPD_ACCESS_LOG}`).
- `server/php-fpm.conf` — Non-root PHP-FPM pool listening on `/tmp/drupal-php-fpm.sock` with `clear_env = no` so container environment variables (`DB_*`, `DRUPAL_*`) are visible to PHP.
- `scripts/start-server.sh` — Starts PHP-FPM and Apache `httpd`. Supports `--foreground` (default, suitable as a container entrypoint logging to stdout/stderr) and `--daemon` (background mode for Dev Spaces).
- `scripts/stop-server.sh` — Gracefully stops both processes and cleans up PID/socket files.

### Step 7: Apply Core `page_content_type` Recipe, Set Front Page, & Export Config
```bash
./vendor/bin/drush recipe core/recipes/page_content_type
# Created published "Welcome to Drupal with GCDS" Basic page (node/3)
./vendor/bin/drush config:set system.site page.front /node/3 --yes
./vendor/bin/drush cache:rebuild
./vendor/bin/drush config:export --yes
```

### Step 8: Add Devfile Commands & Idempotent Bootstrap Script
To make onboarding seamless for other developers opening this repository in OpenShift Dev Spaces:

- Created `scripts/setup-drupal.sh` — an idempotent first-time setup and sync script that installs Composer (if missing, checksum-verified), runs `composer install`, ensures `web/sites/default/files` is writable, waits for the MariaDB sidecar to accept connections, installs Drupal and imports `config/sync/` (matching the exported site UUID so `gcds`, `twig_tools`, `twig_tweak`, and the Basic page type come up automatically) on a fresh database, creates a published Welcome front page if needed, or runs `drush updatedb` + `drush cache:rebuild` on an existing install.
- Added 13 Devfile `2.2.2` commands to `.devfile.yaml` (available via **Terminal -> Run Task... -> devfile** in Dev Spaces):
  - **Setup & Server**: `setup-drupal` (default `build`), `start-server` (default `run`, foreground), `start-server-bg` (daemon), `stop-server`
  - **Composer & Drush**: `composer-install`, `drush-cr`, `drush-cex`, `drush-cim`, `drush-uli`, `drush-watchdog`, `drush-status` (default `test`), `composer-audit`
  - **Database**: `db-shell` (runs an interactive `mariadb` shell directly in the `mariadb` sidecar container)
- *Note on `postStart`*: Kept heavy network installs (`composer install`, `drush site:install`) out of `events.postStart` so Kubernetes `Lifecycle.PostStart` hooks do not slow down or time out workspace startup.

---

## 4. Issues Encountered & Fixes

### Issue 1: Homepage `/` Returned `HTTP 403 Forbidden` After Install
- **Symptom**: `GET /` returned `403 Forbidden` ("Access denied") for anonymous visitors, even though `/user/login` returned `200 OK` and GCDS header/footer components rendered.
- **Cause**: In Drupal `11.5`, the `standard` install profile sets `system.site:page.front` to `/admin/welcome`, which requires authenticated admin access.
- **Fix**: Created a published Basic Page node and set `system.site:page.front` to `/node/3`. This also ensures future OpenShift HTTP readiness/liveness probes against `/` receive `200 OK`.

### Issue 2: `PHP Warning: Zend OPcache can't be temporary enabled`
- **Symptom**: `/tmp/drupal-php-fpm.log` logged `PHP Warning: Zend OPcache can't be temporary enabled (it may be only disabled till the end of request) in Unknown on line 0` on every request.
- **Cause**: `server/php-fpm.conf` set `php_admin_value[opcache.enable] = 1` (and other `PHP_INI_SYSTEM` OPcache settings) inside the `[www]` pool, while OPcache is already loaded and enabled globally via `/etc/php.d/10-opcache.ini`.
- **Fix**: Removed the redundant `php_admin_value[opcache.*]` lines from `server/php-fpm.conf` and restarted PHP-FPM. Warnings disappeared completely.

### Issue 3: `Call to a member function displaySubmitted() on null` Rendering Initial Page Node
- **Symptom**: Creating a `page` node and requesting `/` threw `HTTP 500`: `Uncaught PHP Exception Error: "Call to a member function displaySubmitted() on null" at web/core/modules/node/src/Hook/NodeThemeHooks.php line 198`.
- **Cause**: In Drupal `11.5`, the `standard` profile ships with **0 content types** by default—content types like `page` (`Basic page`) and `article` are now provided as core Recipes (`web/core/recipes/page_content_type`). Creating a node with `type => "page"` before applying the recipe left the node referencing a non-existent `node_type` entity.
- **Fix**: Deleted the orphaned node, applied `core/recipes/page_content_type` via `./vendor/bin/drush recipe core/recipes/page_content_type` (note: Drush resolves recipe paths relative to `web/`), recreated the welcome page (`node/3`), and updated `system.site:page.front`.

### Issue 4: Composer Security Advisory on `guzzlehttp/guzzle` (`8.8.0`)
- **Symptom**: `composer require` reported 1 high-severity advisory (`PKSA-m2sm-vwsc-j9wy` / `GHSA-jxpx-53gf-mvvw`: `Proxy` request header used as HTTP proxy on CLI application servers, affecting `guzzlehttp/guzzle <8.8.1`).
- **Context / Mitigation**: `guzzlehttp/guzzle 8.8.0` is currently pinned by `drupal/core-recommended 11.5.1`. Additionally, Drupal's `web/.htaccess` (`RequestHeader unset Proxy`) strips the incoming `Proxy` header at Apache, mitigating HTTPoxy-style attacks. Track `drupal/core-recommended` patch releases (`11.5.2+`) and run `composer update` before building a production container image.

---

## 5. Verification Results

All checks passed after fixes:
- `GET http://127.0.0.1:8080/` -> `HTTP 200 OK`, renders `<title>Welcome to Drupal with GCDS - Drupal GCDS</title>` with GCDS Web Components (`<gcds-header>`, `<gcds-breadcrumbs>`, `<gcds-heading>`, `<gcds-footer>`) and official GCDS CDN CSS/JS.
- `GET http://127.0.0.1:8080/user/login` -> `HTTP 200 OK` (clean URLs via `mod_rewrite` + `.htaccess`).
- Authenticated `GET /admin/appearance/settings/gcds` -> `HTTP 200 OK` (`<title>GCDS | Drupal GCDS</title>`).
- Simulated OpenShift Route proxy (`Host: drupal-gcds.apps.prime.pitt.ca`, `X-Forwarded-Proto: https`, `X-Forwarded-Port: 443`) -> `HTTP 200 OK` with generated `https://drupal-gcds.apps.prime.pitt.ca/...` canonical URLs.
- Untrusted `Host: evil.example.com` -> `HTTP 400 Bad Request` (`trusted_host_patterns` enforced).
- `./vendor/bin/drush core:requirements --severity=1` -> 0 errors.
- Apache error log and PHP-FPM log clean after final restart.

---

## 6. Daily Workspace Commands

```bash
# Start Apache + PHP-FPM in background (port 8080)
./scripts/start-server.sh --daemon

# Stop Apache + PHP-FPM
./scripts/stop-server.sh

# Run Drush commands
./vendor/bin/drush status
./vendor/bin/drush cache:rebuild
./vendor/bin/drush config:export --yes
./vendor/bin/drush user:login
```

---

## 7. Notes for Future OpenShift Containerization

This setup was structured to minimize rework when building a deployable OpenShift container image:

1. **Base Image**: Use a RHEL 9 / UBI 9 image with `httpd`, `php` (`8.3`), `php-fpm`, and required PHP extensions (`php-mysqlnd`, `php-gd`, `php-mbstring`, `php-xml`, `php-intl`, `php-opcache`, `php-pdo`).
2. **Multi-Stage Build**: Run `composer install --no-dev --optimize-autoloader` in a builder stage and copy `vendor/`, `web/`, `config/`, `server/`, and `scripts/` into the runtime image.
3. **Non-Root / Arbitrary UID Ready**: `server/httpd.conf` and `server/php-fpm.conf` already listen on port `8080`, keep PID/socket/temp files in `/tmp`, and avoid root-only directives. In the `Containerfile`, ensure `/var/www/html/web/sites/default/files` is group-writable (`chgrp -R 0` & `chmod -R g=u`) or backed by a `PersistentVolumeClaim` (`RWX` if scaling >1 replica).
4. **Entrypoint**: `./scripts/start-server.sh --foreground` runs PHP-FPM + Apache in the foreground with logs streaming to `/dev/stdout` and `/dev/stderr`.
5. **OpenShift Configuration via Env Vars / Secrets**:
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` (from Secret)
   - `DRUPAL_HASH_SALT` (from Secret — must be unique per environment)
   - `DRUPAL_TRUSTED_HOSTS` (comma-separated regex matching your OpenShift Route hostname)
   - `DRUPAL_DOCROOT` (e.g. `/var/www/html/web`)
6. **Health Probes**: Configure OpenShift `readinessProbe` and `livenessProbe` via HTTP GET on port `8080` path `/` (or a dedicated lightweight health endpoint).
7. **GCDS Subtheme & Bilingual Support**: Before production, GCDS recommends creating a custom subtheme under `web/themes/custom/` and configuring Drupal multilingual modules (`language`, `locale`, `content_translation`, `config_translation`) for TBS English/French compliance.
