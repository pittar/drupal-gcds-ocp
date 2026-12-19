#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${PROJECT_ROOT}"

echo "==> 1. Ensuring Composer is installed..."
if ! command -v composer >/dev/null 2>&1; then
  mkdir -p "${HOME}/.local/bin"
  EXPECTED_CHECKSUM="$(php -r 'copy("https://composer.github.io/installer.sig", "php://stdout");')"
  php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
  ACTUAL_CHECKSUM="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
  if [[ "${EXPECTED_CHECKSUM}" != "${ACTUAL_CHECKSUM}" ]]; then
    echo "ERROR: Invalid Composer installer checksum." >&2
    rm -f /tmp/composer-setup.php
    exit 1
  fi
  php /tmp/composer-setup.php --install-dir="${HOME}/.local/bin" --filename=composer
  rm -f /tmp/composer-setup.php
  export PATH="${HOME}/.local/bin:${PATH}"
fi
composer --version

echo "==> 2. Installing PHP / Drupal dependencies via Composer..."
composer install --no-interaction

echo "==> 3. Ensuring writable Drupal files directory..."
mkdir -p web/sites/default/files
chmod 775 web/sites/default/files

echo "==> 4. Waiting for MariaDB (${DB_HOST:-127.0.0.1}:${DB_PORT:-3306})..."
php -r '
$host = getenv("DB_HOST") ?: "127.0.0.1";
$port = getenv("DB_PORT") ?: "3306";
$name = getenv("DB_NAME") ?: "drupal";
$user = getenv("DB_USER") ?: "drupal";
$pass = getenv("DB_PASS") ?: "drupal";
for ($i = 1; $i <= 30; $i++) {
  try {
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name}", $user, $pass);
    echo "Connected to MariaDB " . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . "\n";
    exit(0);
  } catch (Exception $e) {
    if ($i === 30) {
      fwrite(STDERR, "ERROR: Could not connect to MariaDB after 30s: " . $e->getMessage() . "\n");
      exit(1);
    }
    sleep(1);
  }
}
'

echo "==> 5. Checking Drupal installation state..."
if ./vendor/bin/drush status --field=bootstrap 2>/dev/null | grep -q "Successful"; then
  echo "Drupal is already installed. Running database updates and cache rebuild..."
  ./vendor/bin/drush updatedb --yes
  ./vendor/bin/drush cache:rebuild
else
  echo "Fresh database detected. Installing Drupal 11..."
  ./vendor/bin/drush site:install standard \
    --site-name="Drupal GCDS" \
    --account-name="${DRUPAL_ADMIN_USER:-admin}" \
    --account-pass="${DRUPAL_ADMIN_PASS:-admin}" \
    --account-mail="${DRUPAL_ADMIN_MAIL:-admin@example.com}" \
    --yes

  if [[ -f config/sync/system.site.yml ]]; then
    echo "Importing tracked configuration from config/sync..."
    SITE_UUID="$(grep '^uuid:' config/sync/system.site.yml | awk '{print $2}')"
    if [[ -n "${SITE_UUID}" ]]; then
      ./vendor/bin/drush config:set system.site uuid "${SITE_UUID}" --yes
    fi
    ./vendor/bin/drush config:import --yes
  else
    echo "Enabling GCDS theme and Basic page recipe..."
    ./vendor/bin/drush pm:install twig_tools twig_tweak --yes
    ./vendor/bin/drush theme:install gcds --yes
    ./vendor/bin/drush config:set system.theme default gcds --yes
    ./vendor/bin/drush recipe core/recipes/page_content_type
  fi

  # Seed public Home, About, and Projects pages & menu links on fresh installs
  if [[ -f scripts/seed-site-pages.php ]]; then
    ./vendor/bin/drush php:script scripts/seed-site-pages.php
  fi

  ./vendor/bin/drush cache:rebuild
fi

echo ""
echo "Drupal + GCDS setup complete!"
echo "Next: run '2. Start Drupal Server (Foreground, Port 8080)' or './scripts/start-server.sh --daemon'."
