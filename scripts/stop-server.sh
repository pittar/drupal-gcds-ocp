#!/usr/bin/env bash
set -euo pipefail

if [[ -f /tmp/drupal-httpd.pid ]]; then
  HTTPD_PID="$(cat /tmp/drupal-httpd.pid)"
  if kill -0 "${HTTPD_PID}" 2>/dev/null; then
    kill "${HTTPD_PID}" || true
    for _ in $(seq 1 30); do
      kill -0 "${HTTPD_PID}" 2>/dev/null || break
      sleep 0.1
    done
  fi
  rm -f /tmp/drupal-httpd.pid
fi

if [[ -f /tmp/drupal-php-fpm.pid ]]; then
  FPM_PID="$(cat /tmp/drupal-php-fpm.pid)"
  if kill -0 "${FPM_PID}" 2>/dev/null; then
    kill "${FPM_PID}" || true
    for _ in $(seq 1 30); do
      kill -0 "${FPM_PID}" 2>/dev/null || break
      sleep 0.1
    done
  fi
  rm -f /tmp/drupal-php-fpm.pid
fi

rm -f /tmp/drupal-php-fpm.sock
echo "Drupal server stopped."
