# `drupal-gcds` Helm Chart

Standard Helm v2 chart for deploying the **Drupal 11 + Government of Canada Design System (GCDS) External API Developer Portal** built on **Red Hat Hardened Images** (`quay.io/pittar-rhdh/drupal-gcds-devportal:latest`) on OpenShift and Kubernetes.

## Defaults Out of the Box

| Setting | Default |
| --- | --- |
| **Namespace** | `rhcl-portal` |
| **Drupal Image** | `quay.io/pittar-rhdh/drupal-gcds-devportal:latest` |
| **Database** | Red Hat Hardened PostgreSQL 18 (`registry.access.redhat.com/hi/postgresql:18`, with `pg_trgm` enabled) |
| **Alternative DB** | Optional Red Hat Hardened MariaDB 10.11 (`registry.access.redhat.com/hi/mariadb:10.11`) or `externalDatabase` |
| **Registry Pull Auth** | `ExternalSecret` `quay-io-credentials` (`ClusterSecretStore/doppler`, key `QUAYIO_DOCKERCFG`) |
| **Keycloak SSO** | `https://keycloak.apps.prime.pitt.ca` (realm `homelab`, client `drupal`) with `ExternalSecret` `drupal-gcds-keycloak` (`ClusterSecretStore/doppler`, key `DRUPAL_KEYCLOAK_CLIENT_SECRET`) |
| **RHCL Bridge API** | `https://api.rhcl.prime.pitt.ca` with `ExternalSecret` `drupal-gcds-rhcl-bridge` (`ClusterSecretStore/doppler`, key `RHCL_BRIDGE_TOKEN`) |
| **Ingress / Exposure** | OpenShift `Route` (edge TLS + HTTP-to-HTTPS redirect) |
| **Bootstrap** | Idempotent `drupal-bootstrap` `initContainer` (`drush site:install` + `config:import` + `seed-site-pages.php` on fresh DB; `updatedb` + `cr` on restarts) |

## Deploy with OpenShift GitOps (Argo CD)

```bash
oc apply -f gitops/argocd/drupal-gcds-app.yaml
```

## Deploy with Helm CLI

### Simplest Install (Uses All Defaults: `rhcl-portal`, Hardened Postgres 18, Built Image)

```bash
helm upgrade --install drupal-gcds ./charts/drupal-gcds \
  --namespace rhcl-portal \
  --create-namespace
```

### Switch Built-in Database to MariaDB Instead of PostgreSQL

```bash
helm upgrade --install drupal-gcds ./charts/drupal-gcds \
  --namespace rhcl-portal \
  --create-namespace \
  --set postgresql.enabled=false \
  --set mariadb.enabled=true
```

### Production (with ESO `doppler` Secrets, Keycloak SSO, & RHCL Bridge)

```bash
helm upgrade --install drupal-gcds ./charts/drupal-gcds \
  --namespace rhcl-portal \
  --create-namespace \
  --set externalSecrets.app.enabled=true \
  --set route.host=drupal-gcds.apps.prime.pitt.ca \
  --set keycloak.baseUrl=https://keycloak.apps.prime.pitt.ca \
  --set keycloak.realm=homelab \
  --set keycloak.clientId=drupal \
  --set rhclBridge.url=https://api.rhcl.prime.pitt.ca \
  --set networkPolicy.enabled=true
```

## Key Values

| Parameter | Default | Description |
| --- | --- | --- |
| `namespace` | `rhcl-portal` | Target namespace for deployed resources (`""` inherits `.Release.Namespace`) |
| `image.repository` | `quay.io/pittar-rhdh/drupal-gcds-devportal` | Drupal container image repository |
| `image.tag` | `latest` | Drupal container image tag |
| `postgresql.enabled` | `true` | Deploy built-in hardened `registry.access.redhat.com/hi/postgresql:18` `StatefulSet` (with `pg_trgm`) |
| `mariadb.enabled` | `false` | Optional built-in hardened `registry.access.redhat.com/hi/mariadb:10.11` `StatefulSet` |
| `externalDatabase.host` | `""` | External DB host (when both `postgresql.enabled` and `mariadb.enabled` are `false`) |
| `replicaCount` | `1` | Replicas (set `persistence.files.accessModes: [ReadWriteMany]` for `> 1`) |
| `route.enabled` | `true` | Create an OpenShift `Route` (TLS `edge` + `Redirect`) |
| `route.host` | `""` | Custom hostname (empty = OpenShift auto-generated host) |
| `bootstrap.enabled` | `true` | Run idempotent `drupal-bootstrap` `initContainer` on startup |
| `cron.enabled` | `true` | Create `CronJob` running `drush cron` every 15 minutes |
| `externalSecrets.imagePullSecret.enabled` | `true` | Sync `QUAYIO_DOCKERCFG` from `ClusterSecretStore/doppler` |
| `externalSecrets.keycloak.enabled` | `true` | Sync `DRUPAL_KEYCLOAK_CLIENT_SECRET` from `ClusterSecretStore/doppler` into `drupal-gcds-keycloak` |
| `externalSecrets.rhclBridge.enabled` | `true` | Sync `RHCL_BRIDGE_TOKEN` from `ClusterSecretStore/doppler` into `drupal-gcds-rhcl-bridge` |
| `externalSecrets.app.enabled` | `false` | Sync app secrets (`DB_PASS`, `DRUPAL_HASH_SALT`, `DRUPAL_ADMIN_PASS`, etc.) via ESO |
| `keycloak.baseUrl` / `realm` / `clientId` | `https://keycloak.apps.prime.pitt.ca` / `homelab` / `drupal` | Keycloak (RHBK 26) OIDC SSO settings |
| `rhclBridge.url` | `https://api.rhcl.prime.pitt.ca` | Base URL of the `portalapi` Provisioning Bridge (via Connectivity Link) |
| `networkPolicy.enabled` | `false` | Restrict ingress to OpenShift router + Drupal-to-DB |
