#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

export DRUPAL_DOCROOT="${DRUPAL_DOCROOT:-${PROJECT_ROOT}/web}"
MODE="${1:---foreground}"

# Resolve binaries across both RHEL/UBI (/usr/sbin) and Red Hat Hardened Images (/usr/bin)
PHP_FPM_BIN="$(command -v php-fpm || echo /usr/sbin/php-fpm)"
HTTPD_BIN="$(command -v httpd || echo /usr/sbin/httpd)"

# Stop any previously running instances cleanly
"${SCRIPT_DIR}/stop-server.sh" >/dev/null 2>&1 || true
rm -f /tmp/drupal-php-fpm.sock

if [[ "${MODE}" == "--daemon" ]]; then
  # Ensure daemon mode writes to a real log file rather than a foreground symlink
  [[ -L /tmp/drupal-php-fpm.log ]] && rm -f /tmp/drupal-php-fpm.log
  export HTTPD_ERROR_LOG="/tmp/drupal-httpd-error.log"
  export HTTPD_ACCESS_LOG="/tmp/drupal-httpd-access.log"

  echo "Starting PHP-FPM (daemon mode)..."
  "${PHP_FPM_BIN}" --fpm-config "${PROJECT_ROOT}/server/php-fpm.conf" --daemonize

  # Wait briefly for Unix socket to appear
  for _ in $(seq 1 30); do
    [[ -S /tmp/drupal-php-fpm.sock ]] && break
    sleep 0.1
  done

  echo "Starting Apache httpd on 0.0.0.0:8080 (daemon mode)..."
  "${HTTPD_BIN}" -f "${PROJECT_ROOT}/server/httpd.conf" -k start

  echo "Drupal server started."
  echo "  Docroot:    ${DRUPAL_DOCROOT}"
  echo "  Listen:     http://0.0.0.0:8080"
  echo "  PHP-FPM:    /tmp/drupal-php-fpm.log"
  echo "  HTTPD logs: ${HTTPD_ERROR_LOG}, ${HTTPD_ACCESS_LOG}"
else
  # Foreground mode (ideal for OpenShift containers & Dev Spaces terminal tasks)
  export HTTPD_ERROR_LOG="/dev/stderr"
  export HTTPD_ACCESS_LOG="/dev/stdout"
  ln -sf /proc/self/fd/2 /tmp/drupal-php-fpm.log

  cleanup() {
    echo "Shutting down httpd and php-fpm..."
    kill "${HTTPD_PID:-}" "${FPM_PID:-}" 2>/dev/null || true
    wait 2>/dev/null || true
  }
  trap cleanup INT TERM

  echo "Starting PHP-FPM..."
  "${PHP_FPM_BIN}" --fpm-config "${PROJECT_ROOT}/server/php-fpm.conf" --nodaemonize &
  FPM_PID=$!

  for _ in $(seq 1 30); do
    [[ -S /tmp/drupal-php-fpm.sock ]] && break
    sleep 0.1
  done

  echo "Starting Apache httpd on 0.0.0.0:8080..."
  "${HTTPD_BIN}" -f "${PROJECT_ROOT}/server/httpd.conf" -DFOREGROUND &
  HTTPD_PID=$!

  wait -n "${FPM_PID}" "${HTTPD_PID}"
  cleanup
fi
