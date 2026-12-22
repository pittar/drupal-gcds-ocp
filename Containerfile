# Multi-stage Containerfile for Drupal 11 + GCDS External API Developer Portal
# Built on Red Hat Hardened Images (registry.access.redhat.com/hi/php:8.5-fpm)
# using the official Red Hat Hardened Images --installroot customization pattern.
#
# Target: OpenShift restricted-v2 SCC (arbitrary non-root UID, GID 0, port 8080).

# -----------------------------------------------------------------------------
# Stage 1: Red Hat Hardened Image base (PHP 8.5 FPM, CIS-hardened)
# -----------------------------------------------------------------------------
FROM registry.access.redhat.com/hi/php:8.5-fpm AS base

# -----------------------------------------------------------------------------
# Stage 2: Build Drupal 11 dependencies with Composer in the hardened builder
# -----------------------------------------------------------------------------
FROM registry.access.redhat.com/hi/php:8.5-fpm-builder AS app-builder
USER 0

# Install php-gd so Composer validates all Drupal platform requirements (ext-gd)
RUN dnf5 install -y --nodocs --setopt=install_weak_deps=False php-gd \
    && dnf5 clean all

WORKDIR /app

# Install PHP/Drupal core and contributed dependencies (cached by lockfile)
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install \
      --no-dev \
      --no-interaction \
      --prefer-dist \
      --optimize-autoloader \
      --no-progress

# Overlay version-controlled Drupal configuration, custom modules, server configs, and scripts
COPY config/ ./config/
COPY scripts/ ./scripts/
COPY server/ ./server/
COPY web/modules/custom/ ./web/modules/custom/
COPY web/sites/default/settings.php ./web/sites/default/settings.php

# Prepare writable files/private directories and OpenShift restricted-v2 permissions
RUN mkdir -p /app/web/sites/default/files /app/web/sites/default/private \
    && chmod +x /app/scripts/start-server.sh /app/scripts/stop-server.sh /app/scripts/setup-drupal.sh \
    && chown -R 65532:0 /app \
    && chmod -R g=u /app \
    && chmod 0755 /app/web/sites/default \
    && chmod 0444 /app/web/sites/default/settings.php \
    && chmod 0775 /app/web/sites/default/files /app/web/sites/default/private

# -----------------------------------------------------------------------------
# Stage 3: Assemble hardened runtime rootfs from Red Hat Hardened Images repos
# -----------------------------------------------------------------------------
FROM registry.access.redhat.com/hi/php:8.5-fpm-builder AS rootfs-builder
USER 0

COPY --from=base / /target/

# Install minimal runtime additions into the hardened base rootfs from signed
# Red Hat Hardened Images (Hummingbird) repositories:
#   - bash, coreutils-single: required for RPM scriptlets, start-server.sh, and drush
#   - php-gd, php-intl, php-cli, php-pgsql: Drupal 11 extensions (PostgreSQL + MariaDB) & Drush CLI
#   - httpd, mailcap: Apache HTTP Server (mpm_event + mod_proxy_fcgi) and /etc/mime.types
RUN dnf5 install -y \
      --installroot=/target \
      --use-host-config \
      --nodocs \
      --setopt=install_weak_deps=False \
      bash \
      coreutils-single \
    && dnf5 install -y \
      --installroot=/target \
      --use-host-config \
      --nodocs \
      --setopt=install_weak_deps=False \
      php-gd \
      php-intl \
      php-cli \
      php-pgsql \
      httpd \
      mailcap \
    && dnf5 clean all --installroot=/target \
    && rm -rf \
         /target/var/cache/* \
         /target/var/log/* \
         /target/usr/share/doc \
         /target/usr/share/man \
         /target/usr/share/locale \
    && mkdir -p /target/var/www/html /target/tmp /target/var/log/httpd /target/run/httpd \
    && chmod 1777 /target/tmp \
    && chown -R 65532:0 /target/var/lib/php /target/var/www/html /target/var/log/httpd /target/run/httpd \
    && chmod -R g+rwX /target/var/lib/php /target/var/www/html /target/var/log/httpd /target/run/httpd

# -----------------------------------------------------------------------------
# Stage 4: Final hardened runtime image (no dnf5, no composer, non-root UID 65532)
# -----------------------------------------------------------------------------
FROM scratch

COPY --from=rootfs-builder /target/ /
COPY --from=app-builder --chown=65532:0 /app /var/www/html

LABEL org.opencontainers.image.title="Drupal 11 + GCDS External API Developer Portal" \
      org.opencontainers.image.description="Drupal 11 + GCDS + RHCL External API Developer Portal built on Red Hat Hardened Images (hi/php:8.5-fpm + Hummingbird httpd)" \
      org.opencontainers.image.source="https://github.com/pittar/drupal-gcds-ocp" \
      org.opencontainers.image.vendor="pittar" \
      io.k8s.display-name="Drupal GCDS Developer Portal" \
      io.k8s.description="Drupal 11 + GCDS External API Developer Portal on Red Hat Hardened Images" \
      io.openshift.expose-services="8080:http" \
      io.openshift.tags="drupal,php,gcds,rhcl,hardened"

ENV HOME=/tmp \
    DRUPAL_DOCROOT=/var/www/html/web \
    PHP_VERSION=8.5 \
    PATH="/var/www/html/vendor/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"

WORKDIR /var/www/html
EXPOSE 8080
USER 65532

ENTRYPOINT ["/var/www/html/scripts/start-server.sh"]
CMD ["--foreground"]
