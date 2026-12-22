# Drupal 11 + GCDS External API Developer Portal (`drupal-gcds-ocp`)

Public-facing **External API Developer Portal** built on **Drupal 11** with the **Government of Canada Design System (GCDS)** theme, **Red Hat Build of Keycloak (RHBK 26)** OpenID Connect SSO, and **Red Hat Connectivity Link (RHCL) 1.5** API catalog discovery & self-service credential management.

Designed to run on **OpenShift** under the `restricted-v2` SCC using **Red Hat Hardened Images** (`registry.access.redhat.com/hi/php:8.5-fpm` and `hi/postgresql:18`), packaged as a Helm chart and deployed via OpenShift GitOps (Argo CD).

---

## Companion Repository & Dependencies

This project works together with the Quarkus provisioning bridge microservice in a separate repository:

| Repository | Role | Repository URL |
| --- | --- | --- |
| **`drupal-gcds-ocp`** *(this repo)* | Drupal 11 + GCDS web portal, public API catalog UI, Keycloak SSO, and self-service "My Applications" dashboard (`web/modules/custom/rhcl_portal`). | <https://github.com/pittar/drupal-gcds-ocp> |
| **`portalapi`** *(companion backend)* | Quarkus (Java 21) **RHCL Portal Provisioning Bridge** (`rhcl-portal-api`) that discovers published RHCL `APIProduct` CRDs from OpenShift and provisions/rotates/revokes `APIKey` credentials on behalf of Drupal. | <https://github.com/pittar/portalapi> |

### How the Two Repositories Connect
- Drupal never holds Kubernetes cluster RBAC or Keycloak Admin credentials directly (**ADR-008**). Instead, `web/modules/custom/rhcl_portal` (`BridgeApiCatalogProvider`) calls `portalapi`'s REST API over HTTPS through Red Hat Connectivity Link:
  - **Base URL**: `RHCL_BRIDGE_URL` (default in Helm chart: `https://api.rhcl.prime.pitt.ca`; appends `/api/v1/apis`, `/api/v1/applications`, `/api/v1/subscriptions`, etc.)
  - **Gateway Auth**: `Authorization: Bearer <RHCL_BRIDGE_TOKEN>` (validated by RHCL Authorino `AuthPolicy/rhcl-portal-api-auth` in `portalapi`)
  - **Developer Tenancy Headers**: For authenticated requests, Drupal forwards `X-Portal-User-Sub`, `X-Portal-User-Email`, and `X-Portal-Org-Id` from the logged-in user's Keycloak OIDC profile.
- **Shared Secret (`RHCL_BRIDGE_TOKEN`)**: Stored once in **Doppler** (`ClusterSecretStore/doppler`) and synced into both namespaces via External Secrets Operator:
  - `rhcl-portal` (`ExternalSecret/drupal-gcds-rhcl-bridge` -> consumed by Drupal as `RHCL_BRIDGE_TOKEN`)
  - `rhcl-portal-api` (`ExternalSecret/rhcl-portal-api-token` -> validated by Authorino on the RHCL Gateway)

### Working on This Repository Independently
You do **not** need to run `portalapi` locally to develop or test changes in `drupal-gcds-ocp`:
- **Against the deployed RHCL Gateway**: Set `RHCL_BRIDGE_URL=https://api.rhcl.prime.pitt.ca` and `RHCL_BRIDGE_TOKEN=<token>` in your environment (or git-ignored `web/sites/default/settings.local.php`).
- **Against a local `portalapi` instance**: Clone [`portalapi`](https://github.com/pittar/portalapi) and run `./mvnw quarkus:dev` (listens on port `8081` alongside Drupal on `8080`); `settings.php` defaults `RHCL_BRIDGE_URL` to `http://127.0.0.1:8081` when unset.
- **Offline / Mock mode**: Swap `rhcl_portal.catalog_provider` to `MockApiCatalogProvider` when working purely on UI/theming without cluster access.

### Platform Dependencies (OpenShift)
- **Red Hat Connectivity Link (RHCL) 1.5** (exposing [`portalapi`](https://github.com/pittar/portalapi) at `https://api.rhcl.prime.pitt.ca/api/v1`)
- **Red Hat Build of Keycloak (RHBK 26)** (`https://keycloak.apps.prime.pitt.ca`, realm `homelab`, client `drupal`, valid redirect URI `https://drupal-gcds.apps.prime.pitt.ca/openid-connect/generic`)
- **External Secrets Operator (`external-secrets.io/v1`)** with `ClusterSecretStore/doppler` containing:
  - `QUAYIO_DOCKERCFG` — Quay.io push/pull credentials
  - `DRUPAL_KEYCLOAK_CLIENT_SECRET` — Keycloak OIDC client secret for `drupal`
  - `RHCL_BRIDGE_TOKEN` — Shared Bearer token for `portalapi`
- **OpenShift Pipelines (Tekton `v1`)** and **OpenShift GitOps (Argo CD)**

---

## Key Features

- **Government of Canada Design System (GCDS)**: Uses `drupal/gcds` for public editorial pages (`/`, `/about`, `/projects`) and site chrome.
- **Theme-Agnostic Reusable Module (`web/modules/custom/rhcl_portal`)**: Zero dependency on `drupal/gcds`; uses scoped `.rhcl-portal` CSS tokens (`--rhcl-*`) that inherit `--gcds-*` when GCDS is active and fall back cleanly on any other Drupal theme (**ADR-003**).
- **Public Discovery, Authenticated Sign-Up**: `/developer-portal` and `/developer-portal/apis/{slug}` are public and uncached for live discovery (`options.no_cache: 'TRUE'`). Keycloak OIDC login is only required to request credentials or manage applications under `/developer-portal/my-apps` (**ADR-006**).
- **Zero Secrets in Drupal DB**: Newly provisioned or rotated API keys are proxied once with `Cache-Control: no-store` and never persisted in Drupal's database (**ADR-007**).
- **Multi-Protocol Catalog Support**: Renders REST APIs, gRPC APIs, OpenAI-compatible vLLM / LLM models (with model metadata, token quotas, and SDK snippets), and MCP servers.

---

## Repository Layout

```text
drupal-gcds-ocp/
├── Containerfile                       # Multi-stage Red Hat Hardened PHP 8.5 + httpd image
├── composer.json / composer.lock       # Drupal 11 + GCDS + openid_connect + Drush
├── config/sync/                        # Exported Drupal configuration-as-code (ADR-009)
├── web/
│   ├── modules/custom/rhcl_portal/     # Theme-agnostic Developer Portal Drupal module
│   └── sites/default/settings.php      # Env-var wiring for DB, Keycloak OIDC, and portalapi
├── server/                             # Non-root Apache httpd + PHP-FPM configs (port 8080)
├── scripts/                            # Dev Spaces bootstrap, start/stop, and page seeding scripts
├── charts/drupal-gcds/                 # OpenShift/K8s Helm chart (Drupal + hardened Postgres 18 + ESO)
├── gitops/
│   ├── argocd/                         # Argo CD Applications (drupal-gcds & drupal-gcds-cicd)
│   └── cicd/                           # Tekton v1 Pipeline & PipelineRun template
├── DESIGN_DECISIONS.md                 # Architecture Decision Records (ADR-001 through ADR-012)
└── portal.md                           # Target system architecture & phased roadmap
```

---

## Environment Variables (`settings.php`)

All runtime secrets and integration endpoints are injected via environment variables (managed by ESO in OpenShift and Dev Spaces — **ADR-010**):

| Variable | Description | Default / Source |
| --- | --- | --- |
| `DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Database connection (`pgsql` in OpenShift, `mysql` in Dev Spaces) | Chart `Secret/drupal-gcds-secrets` |
| `DRUPAL_HASH_SALT`, `DRUPAL_TRUSTED_HOSTS`, `DRUPAL_REVERSE_PROXY` | Drupal core security & reverse proxy settings | Chart / `settings.php` defaults |
| `KEYCLOAK_ENABLED`, `KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_ID` | Keycloak OIDC SSO endpoints & client | `https://keycloak.apps.prime.pitt.ca` / `homelab` / `drupal` |
| `KEYCLOAK_CLIENT_SECRET` | Keycloak OIDC client secret | `ExternalSecret/drupal-gcds-keycloak` (`DRUPAL_KEYCLOAK_CLIENT_SECRET`) |
| `RHCL_BRIDGE_URL` | Base URL of `portalapi` (without `/api/v1`) | `https://api.rhcl.prime.pitt.ca` (local default: `http://127.0.0.1:8081`) |
| `RHCL_BRIDGE_TOKEN` | Bearer token for Connectivity Link `AuthPolicy` | `ExternalSecret/drupal-gcds-rhcl-bridge` (`RHCL_BRIDGE_TOKEN`) |
| `RHCL_BRIDGE_TIMEOUT`, `RHCL_PORTAL_MODE` | Bridge HTTP timeout (seconds) & mode (`bridge`) | `5` / `bridge` |

---

## Keycloak Client Setup

Drupal authenticates developers using `drupal/openid_connect` (the `generic` OIDC client, relabeled **Keycloak** by `rhcl_portal`). `web/sites/default/settings.php` derives the authorization, token, and userinfo endpoints automatically from `KEYCLOAK_BASE_URL` and `KEYCLOAK_REALM`.

### 1. Create the OIDC Client in Keycloak (RHBK 26)
In the Keycloak Admin Console, select your target realm (e.g., `homelab`), navigate to **Clients -> Create client**, and configure:

1. **General settings**
   - **Client type**: `OpenID Connect`
   - **Client ID**: `drupal` *(or any ID matching `keycloak.clientId` / `KEYCLOAK_CLIENT_ID`)*
2. **Capability config**
   - **Client authentication**: `On` *(confidential client — required so Keycloak issues a Client Secret)*
   - **Authorization**: `Off`
   - **Authentication flow**: enable **Standard flow** *(Authorization Code Flow; Direct access grants and Implicit flow can remain disabled)*
3. **Login settings**
   - **Root URL / Home URL**: `https://drupal-gcds.apps.prime.pitt.ca` *(your Drupal portal URL)*
   - **Valid redirect URIs**:
     - `https://drupal-gcds.apps.prime.pitt.ca/openid-connect/generic` *(required — `drupal/openid_connect` always posts back to `/openid-connect/generic`)*
     - *(Optional, for local / Dev Spaces testing)* `http://localhost:8080/openid-connect/generic` and/or `https://<devspaces-drupal-host>/openid-connect/generic`
   - **Valid post logout redirect URIs**: `https://drupal-gcds.apps.prime.pitt.ca/*`
   - **Web origins**: `+` *(or `https://drupal-gcds.apps.prime.pitt.ca`)*

### 2. Store the Client Secret in Doppler
1. Open the newly created client's **Credentials** tab and copy the **Client secret**.
2. Save it in Doppler (backed by `ClusterSecretStore/doppler`) under key **`DRUPAL_KEYCLOAK_CLIENT_SECRET`**.
3. The Helm chart's `ExternalSecret/drupal-gcds-keycloak` automatically syncs it into `Secret/drupal-gcds-keycloak` (`KEYCLOAK_CLIENT_SECRET`) in namespace `rhcl-portal`.

### 3. Claims & Optional Organization Mapping
- Standard OIDC scopes (`openid`, `email`, `profile`) provide `sub`, `email`, and `name`/`preferred_username`. Drupal automatically links existing accounts (`connect_existing_users: true`) or provisions a Drupal user on first login (`override_registration_settings: true`) and forwards `X-Portal-User-Sub` and `X-Portal-User-Email` to `portalapi`.
- *(Optional)* If you enable **Keycloak Organizations** or add a protocol mapper emitting `organization` / `org_id` claims, `rhcl_portal_openid_connect_post_authorize()` captures them automatically and forwards `X-Portal-Org-Id` to `portalapi` for organization-scoped application tenancy.
- Ensure Keycloak users have a valid **email address** configured — `portalapi` requires a valid `X-Portal-User-Email` header when creating RHCL `APIKey` requests.

### 4. Configure Helm Values
Match your realm and client ID in `charts/drupal-gcds/values.yaml` (or `gitops/argocd/drupal-gcds-app.yaml`):

```yaml
keycloak:
  enabled: true
  baseUrl: https://keycloak.apps.prime.pitt.ca
  realm: homelab
  clientId: drupal
  tlsVerify: true

externalSecrets:
  keycloak:
    enabled: true
    remoteRefKey: DRUPAL_KEYCLOAK_CLIENT_SECRET
```

---

## Local Development (OpenShift Dev Spaces / Linux)

1. Bootstrap Drupal, import `config/sync/`, and seed site pages:
   ```bash
   ./scripts/setup-drupal.sh
   ```
2. Start Apache + PHP-FPM on port `8080`:
   ```bash
   ./scripts/start-server.sh --daemon
   ```
3. Stop the local server:
   ```bash
   ./scripts/stop-server.sh
   ```
4. Export configuration changes back to Git (`config/sync/`):
   ```bash
   ./vendor/bin/drush config:export --yes
   ```

---

## Container Build & OpenShift GitOps Deployment

### 1. Build & Push Container Image (Tekton)
Builds `quay.io/pittar-rhdh/drupal-gcds-devportal:latest` from `./Containerfile` in namespace `drupal-gcds-cicd`:

```bash
# One-time: register CI/CD Argo CD Application
oc apply -f gitops/argocd/drupal-gcds-cicd-app.yaml

# Trigger a fresh image build from main
oc create -f gitops/cicd/pipelinerun.yaml
```

### 2. Deploy Runtime (Argo CD + Helm Chart)
Deploys Drupal + hardened PostgreSQL 18, OpenShift `Route`, CronJob, and Doppler `ExternalSecret`s into namespace `rhcl-portal`:

```bash
# Register runtime Argo CD Application
oc apply -f gitops/argocd/drupal-gcds-app.yaml

# After a fresh :latest image push, roll the Deployment to pull it
oc -n rhcl-portal rollout restart deploy/drupal-gcds
```

For full Helm chart values and CLI installation options, see [`charts/drupal-gcds/README.md`](charts/drupal-gcds/README.md).

---

## Further Documentation

- [`DESIGN_DECISIONS.md`](DESIGN_DECISIONS.md) — Architecture Decision Records (ADR-001–ADR-012)
- [`portal.md`](portal.md) — End-to-end architecture and phased roadmap
- [`charts/drupal-gcds/README.md`](charts/drupal-gcds/README.md) — Helm chart values and deployment guide
- [`gitops/README.md`](gitops/README.md) — Tekton CI/CD pipeline details
- [`portalapi` Repository](https://github.com/pittar/portalapi) — Companion RHCL Portal Provisioning Bridge backend
