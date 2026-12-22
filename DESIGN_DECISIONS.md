# Architecture & Design Decisions

This is a **living document** recording the key architectural, technology, security, and UX decisions made for this repository. Decisions are recorded in a lightweight **Architecture Decision Record (ADR)** format so new contributors (and future phases) can understand *what* was decided, *why*, *what alternatives were weighed*, and *when to revisit*.

> **Related Docs**:
> - `portal.md` — End-to-end target architecture & phased roadmap (Drupal 11 + GCDS + RHCL 1.5 + RHBK 26)
> - `SETUP_LOG.md` — Baseline Drupal 11 + GCDS + Apache/PHP-FPM environment setup log
> - `PORTAL_UI_LOG.md` — Developer Portal UI & Keycloak OIDC implementation progress log

---

## Decision Index

| ID | Decision | Status | Date |
| --- | --- | --- | --- |
| [ADR-001](#adr-001-drupal-115--php-83-on-non-root-apache--php-fpm) | Drupal 11.5 + PHP 8.3 on Non-Root Apache + PHP-FPM | Accepted | 2026-12-19 |
| [ADR-002](#adr-002-government-of-canada-design-system-gcds-as-the-site-theme) | Government of Canada Design System (GCDS) as the Site Theme | Accepted | 2026-12-19 |
| [ADR-003](#adr-003-theme-agnostic-reusable-developer-portal-module-rhcl_portal) | Theme-Agnostic Reusable Developer Portal Module (`rhcl_portal`) | Accepted | 2026-12-19 |
| [ADR-004](#adr-004-red-hat-connectivity-link-rhcl-15-as-the-api-gateway--policy-plane) | Red Hat Connectivity Link (RHCL 1.5) as API Gateway & Policy Plane | Accepted | 2026-12-19 |
| [ADR-005](#adr-005-keycloak-sso-via-drupalopenid_connect-17--secret-free-config) | Keycloak SSO via `drupal/openid_connect:^1.7` & Secret-Free Config | Accepted | 2026-12-19 |
| [ADR-006](#adr-006-public-site--public-api-discovery-login-required-only-for-api-sign-up) | Public Site & Public API Discovery; Login Required Only on API Sign-Up | Accepted | 2026-12-19 |
| [ADR-007](#adr-007-hybrid-api-access-model-oauth-20-first-with-zero-secrets-in-drupal-db) | Hybrid API Access Model (OAuth 2.0 First) & Zero Secrets in Drupal DB | Accepted | 2026-12-19 |
| [ADR-008](#adr-008-portal-provisioning-bridge-boundary--apicatalogproviderinterface-seam) | Portal Provisioning Bridge Boundary & `ApiCatalogProviderInterface` Seam | Accepted | 2026-12-19 |
| [ADR-009](#adr-009-configuration-as-code-configsync--idempotent-workspace-scripts) | Configuration-as-Code (`config/sync/`) & Idempotent Workspace Scripts | Accepted | 2026-12-19 |
| [ADR-010](#adr-010-secret-management-via-external-secrets-operator-eso-as-environment-variables) | Secret Management via External Secrets Operator (ESO) as Env Vars | Accepted | 2026-12-19 |
| [ADR-011](#adr-011-label-driven-rhcl-namespace-discovery--least-privilege-bridge-rbac) | Label-Driven RHCL Namespace Discovery & Least-Privilege Bridge RBAC | Accepted | 2026-12-20 |
| [ADR-012](#adr-012-red-hat-hardened-images--gitops-tekton-build-pipeline) | Red Hat Hardened Images & GitOps Tekton Build Pipeline | Accepted | 2026-12-22 |

---

## ADR-001: Drupal 11.5 + PHP 8.3 on Non-Root Apache + PHP-FPM

- **Status**: Accepted (2026-12-19)
- **Context**: The workspace runs in OpenShift Dev Spaces (`registry.redhat.io/devspaces/udi-rhel9:3.32.1`, PHP `8.3.37`, Apache `2.4.62`, MariaDB `10.11` sidecar) and targets production deployment on OpenShift under the `restricted-v2` SCC (arbitrary non-root UID, non-privileged port `8080`).
- **Decision**:
  - Pin Drupal core to `drupal/recommended-project:^11` (`11.5.x`) rather than Drupal 12 (which requires PHP `>=8.5`).
  - Run real non-root Apache `httpd` (`mpm_event`) + `php-fpm` on port `8080` (`server/httpd.conf`, `server/php-fpm.conf`, `scripts/start-server.sh`) instead of PHP's single-threaded built-in server.
- **Alternatives Considered**:
  - *PHP built-in web server (`php -S`)*: Simpler locally, but ignores `.htaccess` clean URLs/headers and diverges sharply from an OpenShift RHEL 9/UBI 9 container image.
  - *Red Hat Developer Hub (RHDH) alone*: Ideal for an **internal** developer portal, but does not provide public Canada.ca/GCDS branding, bilingual editorial CMS workflows, or strict isolation from internal cluster/Backstage systems.
- **Consequences**: Local Dev Spaces runtime closely mirrors the future UBI 9 `Containerfile` with minimal rework.

---

## ADR-002: Government of Canada Design System (GCDS) as the Site Theme

- **Status**: Accepted (2026-12-19)
- **Context**: The external portal needs Government of Canada visual identity, official-languages (EN/FR) readiness, and WCAG 2.1 AA accessibility out of the box.
- **Decision**: Install and activate `drupal/gcds:^1.0` as this site's default theme, using its official Web Components (`<gcds-header>`, `<gcds-top-nav>`, `<gcds-card>`, `<gcds-grid>`, `<gcds-notice>`, `<gcds-footer>`) for site-wide chrome and public editorial pages (`Home`, `About`, `Projects`).
- **Alternatives Considered**:
  - *Custom theme from scratch*: High accessibility and Canada.ca compliance maintenance cost.
  - *WXT (Web Experience Toolkit) distribution*: Heavier opinionated distribution; `drupal/gcds` is the modern, lightweight GC Web Components theme targeting Drupal 10.3/11.
- **Consequences**: Site pages inherit GCDS branding and accessibility automatically. Before production, a custom GCDS subtheme (`web/themes/custom/gcds_portal`) and Drupal multilingual modules (`language`, `locale`, `content_translation`, `config_translation`) should be added for full EN/FR parity.

---

## ADR-003: Theme-Agnostic Reusable Developer Portal Module (`rhcl_portal`)

- **Status**: Accepted (2026-12-19)
- **Context**: While this repository uses GCDS, the Developer Portal itself should be portable so **anyone can add it to their Drupal instance regardless of theme** (Olivero, Bootstrap, Gin, Claro, Stark, custom themes, or GCDS).
- **Decision**:
  - Build all Developer Portal functionality, routes, Twig templates, CSS, and vanilla JS in a standalone custom Drupal module (`web/modules/custom/rhcl_portal`) with **zero dependency on `drupal/gcds`** and zero hardcoded `<gcds-*>` tags inside module templates.
  - Scope all module styles under `.rhcl-portal` using CSS custom properties (`--rhcl-*`) that inherit `--gcds-*` design tokens when GCDS is active and fall back to WCAG AA neutral defaults on any other theme.
  - Keep site-specific pages (`Home`, `About`, `Projects`) outside the module (`scripts/seed-site-pages.php` + standard Drupal content), and have `rhcl_portal` contribute only a single top-level **Developer Portal** menu link.
- **Alternatives Considered**:
  - *Building portal UI directly with `<gcds-*>` components in Twig*: Tightly coupled to GCDS; would break or look unstyled on non-GCDS Drupal sites.
  - *Embedding a React/Vue SPA*: Adds a Node/bundler build pipeline and loses native Drupal Twig theming, translation (`|t`), and theme override ergonomics.
- **Consequences**: Downstream Drupal sites can install `rhcl_portal` on any theme and optionally override its Twig templates or `--rhcl-*` CSS variables to match their own brand.

---

## ADR-004: Red Hat Connectivity Link (RHCL 1.5) as the API Gateway & Policy Plane

- **Status**: Accepted (2026-12-19)
- **Context**: External APIs running on OpenShift require standardized gateway routing, JWT/API Key authentication, tiered rate limiting, and declarative GitOps publishing.
- **Decision**:
  - Treat **RHCL 1.5** (`kuadrant.io/v1` and `devportal.kuadrant.io` CRDs on Kubernetes Gateway API / Envoy) as the single source of truth for published APIs (`APIProduct`), authentication (`AuthPolicy` via Authorino), and tiered quotas (`RateLimitPolicy` via Limitador).
  - Avoid experimental/unsupported `OIDCPolicy` (use `AuthPolicy` with JWT validation instead) and avoid relying on Technology Preview `PlanPolicy` for GA SLAs until it graduates to GA.
  - Design the catalog data model to support REST (`HTTPRoute`), gRPC (`GRPCRoute`), and **MCP Gateway 1.0 (GA)** AI tool servers side by side.
- **Consequences**: API teams publish APIs declaratively via GitOps; the Drupal portal surfaces live RHCL metadata enriched with editorial documentation.

---

## ADR-005: Keycloak SSO via `drupal/openid_connect:^1.7` & Secret-Free Config

- **Status**: Accepted & Live-Verified (2026-12-19)
- **Context**: External developers authenticate via Keycloak / Red Hat Build of Keycloak (RHBK 26). Client secrets must never be committed to Git or exported to `config/sync/`.
- **Decision**:
  - Use the stable **`drupal/openid_connect:^1.7`** (`1.7.0`, Drupal 11 compatible) generic OIDC client rather than the `3.0@alpha` branch + `drupal/keycloak` for now, keeping the dependency footprint stable and minimal.
  - Relabel the generic client to **"Keycloak"** via `rhcl_portal_openid_connect_client_info_alter()`, enable auto-provisioning of Drupal accounts on first login (`override_registration_settings: true`, `connect_existing_users: true`), and capture Keycloak profile/organization claims into Drupal's `user.data` via `rhcl_portal_openid_connect_post_authorize()`.
  - Inject Keycloak endpoints, Client ID, and Client Secret via environment variables in `web/sites/default/settings.php` (`KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_ID`, `KEYCLOAK_CLIENT_SECRET`), supplied by External Secrets Operator (see [ADR-010](#adr-010-secret-management-via-external-secrets-operator-eso-as-environment-variables)). Git-ignored `web/sites/default/settings.local.php` is used only as a temporary local fallback when ESO env vars are not yet mounted.
- **Alternatives Considered**:
  - *`drupal/openid_connect:^3.0@alpha` + `drupal/keycloak:^2.2`*: Offers built-in Keycloak single sign-out, group-to-role sync, and EN/FR locale sync, but depends on an alpha release of `openid_connect` 3.x.
  - *Storing client secret in Drupal DB / `config/sync/`*: Unacceptable security risk for version-controlled config.
- **Revisit Trigger**: Re-evaluate upgrading to `drupal/openid_connect` 3.x + `drupal/keycloak` once `openid_connect` 3.x reaches stable or if Keycloak front-channel single sign-out / automatic group-to-role mapping becomes required.

---

## ADR-006: Public Site & Public API Discovery; Login Required Only for API Sign-Up

- **Status**: Accepted (2026-12-19)
- **Context**: External developers and partners evaluate APIs, documentation, and rate-limit tiers before deciding to create an account.
- **Decision**:
  - Keep the main Drupal site (`/`, `/about`, `/projects`), the Developer Portal catalog (`/developer-portal`), and API detail/documentation pages (`/developer-portal/apis/{slug}`) **public** (no login required).
  - Require Keycloak authentication only when a visitor wants to **request API credentials** (inline sign-in prompt in the API detail **Request API Access** sidebar) or manage applications under **My Applications** (`/developer-portal/my-apps`), returning the user directly to the page they started from after Keycloak login.
- **Alternatives Considered**:
  - *Gating the entire Developer Portal behind login*: Adds friction to external API discovery and hurts public transparency/SEO.
- **Consequences**: Balances frictionless public discovery with authenticated, auditable credential issuance.

---

## ADR-007: Hybrid API Access Model (OAuth 2.0 First) & Zero Secrets in Drupal DB

- **Status**: Accepted (2026-12-19)
- **Context**: Partner/production APIs require short-lived, revocable, scoped tokens, while open-data/sandbox APIs benefit from low-friction quickstart keys. Meanwhile, Drupal is an internet-facing CMS and should never be a secret store.
- **Decision**:
  - Standardize on **OAuth 2.0 / JWT via RHBK 26** (`client_credentials`, short-lived 5–15 min tokens, `scope`/`api_plan`/`org_id` claims) as the primary model for production and partner APIs.
  - Optionally support **RHCL native `APIKey` CRDs** (`devportal.kuadrant.io`) for low-friction open-data and sandbox APIs.
  - **Zero secrets in Drupal MariaDB**: Never persist RHBK `client_secret` values or RHCL API keys in Drupal fields/tables. Display newly issued or rotated secrets **once** in an uncached response (`Cache-Control: no-store`).
- **Consequences**: Limits blast radius if the CMS database is ever compromised, and keeps credential lifecycle authoritative in RHBK 26 / RHCL.

---

## ADR-008: Portal Provisioning Bridge Boundary & `ApiCatalogProviderInterface` Seam

- **Status**: Accepted (2026-12-19)
- **Context**: Granting an internet-facing Drupal pod direct cluster-wide Kubernetes RBAC or Keycloak realm-admin credentials violates least-privilege security boundaries. Additionally, UI development should not block on backend cluster plumbing.
- **Decision**:
  - Place a lightweight, stateless **Portal Provisioning Bridge** microservice (internal OpenShift Deployment restricted via `NetworkPolicy`) between Drupal and OpenShift/RHBK 26 to sync `APIProduct` CRDs, enforce user/org tenancy checks, provision OAuth clients / `APIKey` CRs, and emit audit logs.
  - In `rhcl_portal`, isolate all catalog and application reads behind `Drupal\rhcl_portal\Catalog\ApiCatalogProviderInterface` (`rhcl_portal.catalog_provider` service). Currently wired to `MockApiCatalogProvider` for UI preview; Phase 2 will swap in `BridgeApiCatalogProvider` without rewriting controllers or Twig templates.
- **Alternatives Considered**:
  - *Drupal calling the Kubernetes API & Keycloak Admin REST API directly*: Too much privilege on an internet-facing CMS pod and tighter coupling to K8s/Keycloak client libraries in PHP.
- **Consequences**: Clean security boundary and fast incremental delivery from mocked UI to live RHCL integration.

---

## ADR-009: Configuration-as-Code (`config/sync/`) & Idempotent Workspace Scripts

- **Status**: Accepted (2026-12-19)
- **Context**: Contributors open fresh OpenShift Dev Spaces workspaces and future OpenShift builds must reproduce the exact Drupal configuration deterministically.
- **Decision**:
  - Track Drupal configuration in `config/sync/` (`drush config:export`), ignore Composer-managed `vendor/`, `web/core/`, `web/modules/contrib/`, `web/themes/contrib/`, and `settings.local.php` in `.gitignore`.
  - Maintain idempotent scripts (`scripts/setup-drupal.sh`, `scripts/seed-site-pages.php`, `scripts/start-server.sh`, `scripts/stop-server.sh`) so fresh workspaces bootstrap cleanly without manual click-ops.
- **Consequences**: Repeatable environments across Dev Spaces and OpenShift deployments.

---

## ADR-010: Secret Management via External Secrets Operator (ESO) as Env Vars

- **Status**: Accepted (2026-12-19)
- **Context**: Sensitive configuration (database credentials, `DRUPAL_HASH_SALT`, Keycloak OIDC client secret, and future Provisioning Bridge / GC Notify credentials) must never be committed to Git, stored in `config/sync/`, or manually duplicated across workspaces and clusters.
- **Decision**:
  - Use **External Secrets Operator (ESO)** (`ExternalSecret` -> Kubernetes `Secret`) as the standard mechanism to inject runtime secrets as **environment variables** in **both OpenShift Dev Spaces and OpenShift production** environments.
  - All secret-backed Drupal settings must be readable via `getenv()` in `web/sites/default/settings.php` (matching `server/php-fpm.conf`'s `clear_env = no` so Apache/PHP-FPM workers inherit container environment variables):
    - **Database**: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`
    - **Drupal Core**: `DRUPAL_HASH_SALT`, `DRUPAL_TRUSTED_HOSTS`
    - **Keycloak OIDC**: `KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_ID`, `KEYCLOAK_CLIENT_SECRET` (optional `KEYCLOAK_TLS_VERIFY`)
    - **Future Phase 2+ Integrations**: `RHCL_BRIDGE_URL`, `RHCL_BRIDGE_CLIENT_ID` / `RHCL_BRIDGE_CLIENT_SECRET` (or `RHCL_BRIDGE_TOKEN`), `GCNOTIFY_API_KEY`
  - **OpenShift Dev Spaces**: Sync the `ExternalSecret` into a `Secret` in the user's Dev Spaces namespace labeled with `controller.devfile.io/mount-to-devworkspace: "true"` and `controller.devfile.io/mount-as: env` so every workspace automatically receives the env vars without needing `settings.local.php`.
  - **OpenShift Production**: Consume the ESO-managed `Secret` in the Drupal `Deployment` via `envFrom[].secretRef` (or explicit `env[].valueFrom.secretKeyRef`).
  - Keep `web/sites/default/settings.local.php` (git-ignored) strictly as an optional local developer fallback and remove it once ESO env-var injection is active in Dev Spaces.
- **Alternatives Considered**:
  - *Manual `settings.local.php` files per workspace*: Easy to lose when workspaces are recreated and drifts from production deployment mechanics.
  - *Storing secrets in Drupal's database / `config/sync/`*: Risks accidental Git leakage and complicates rotation.
  - *Mounted secret files (`drupal/key` file provider)*: Viable alternative, but environment variables via ESO work uniformly across Dev Spaces (`mount-as: env`), `settings.php`, PHP-FPM, and OpenShift `Deployment`s with zero extra Drupal modules required.
- **Consequences**:
  - Any new integration added to this repository (e.g., Portal Provisioning Bridge, GC Notify, Redis/S3) **must** read its secrets from environment variables wired in `settings.php` so ESO can manage them consistently across Dev Spaces and production.
  - Because `settings.local.php` is included at the bottom of `settings.php`, remove local `settings.local.php` overrides once ESO env vars are mounted in Dev Spaces so `settings.local.php` does not accidentally shadow ESO-injected values.

---

## ADR-011: Label-Driven RHCL Namespace Discovery & Least-Privilege Bridge RBAC

- **Status**: Accepted (2026-12-20)
- **Context**: The Quarkus Portal Provisioning Bridge (`portalapi`) must discover RHCL 1.5 `APIProduct` CRDs and their associated Gateway API / Kuadrant policies across an OpenShift cluster that also hosts system namespaces (`openshift-*`, `kube-*`, `kuadrant-system`), internal-only APIs (potentially surfaced in Red Hat Developer Hub), and non-production namespaces. Scanning every namespace cluster-wide increases blast radius, requires broad cluster-wide RBAC, and risks leaking internal APIs into the public external portal.
- **Decision**:
  - Use an explicit **Kubernetes Namespace label** (`portal.rhcl.io/external-catalog: "true"`) as the opt-in signal for namespaces eligible to publish APIs to the external Developer Portal. (A label rather than an annotation is required for server-side Kubernetes `labelSelector` filtering and Informer watches.)
  - Enforce **defense in depth** with two gates: a namespace must carry `portal.rhcl.io/external-catalog: "true"` **and** individual `APIProduct` CRs must have `spec.publishStatus: Published` (with optional `APIProduct`-level label `portal.rhcl.io/external-catalog: "false"` to exclude an internal API inside a shared namespace).
  - Use **per-namespace least-privilege RBAC** (`portalapi/manifests/rbac/`):
    - Cluster-wide read-only access is limited strictly to `namespaces` (for label-based discovery) and `gateways.gateway.networking.k8s.io` (to resolve shared `Gateway` hostnames referenced by `HTTPRoute.spec.parentRefs`).
    - A `ClusterRole` (`portalapi-catalog-reader`) grants read-only access strictly to RHCL/Gateway metadata CRDs (`apiproducts`, `httproutes`, `grpcroutes`, `authpolicies`, `ratelimitpolicies`, `tokenratelimitpolicies`, `planpolicies` — zero access to `Secrets`, `ConfigMaps`, or workloads). *(Updated 2026-12-22)* In GitOps (`portalapi/gitops/deploy/rbac-catalog-reader.yaml`), this read-only role is bound via a single `ClusterRoleBinding` to `ServiceAccount/portalapi` so onboarding a new API namespace only requires the `portal.rhcl.io/external-catalog: "true"` label (and also allows reading Gateway-inherited policies). Per-namespace `RoleBinding`s remain optional for stricter multi-tenant clusters.
    - `APIKey` and `Secret` write permissions are restricted via a namespace-scoped `Role` strictly to the dedicated portal consumer namespace (`rhcl-portal` by default, configurable via `PORTAL_CONSUMER_NAMESPACE`; never cluster-wide `Secret` access). **Prerequisite**: this consumer namespace must exist in the cluster (managed declaratively via `portalapi/manifests/rbac/namespace.yaml`) before `portalapi` can provision any `APIKey` CRs.
  - Support an explicit `PORTAL_WATCH_NAMESPACES` comma-separated override in `portalapi` for local Dev Spaces development when cluster-wide `list namespaces` RBAC is not available.
- **Alternatives Considered**:
  - *Namespace annotation (`annotations`)*: Cannot be filtered server-side by the Kubernetes API server; forces listing all namespaces and filtering in application code.
  - *Static namespace list only*: Requires editing `portalapi` config and redeploying whenever a new API team onboards.
  - *Unscoped cluster-wide CRD reads across all namespaces*: Unnecessarily broad RBAC and higher risk of exposing internal or sandbox namespaces.
- **Consequences**:
  - Onboarding a new API namespace via GitOps is a self-contained two-step pattern: add label `portal.rhcl.io/external-catalog: "true"` on the `Namespace` and add a `RoleBinding` granting `ServiceAccount/portalapi` the `portalapi-catalog-reader` `ClusterRole` (see `portalapi/manifests/rbac/rolebinding-api-namespace-example.yaml`).
  - `portalapi` must gracefully handle and log `403 Forbidden` if a namespace carries the discovery label before its `RoleBinding` has been applied.

---

## ADR-012: Red Hat Hardened Images & GitOps Tekton Build Pipeline

- **Status**: Accepted (2026-12-22)
- **Context**: Containerizing Drupal 11 + GCDS for OpenShift requires a minimal-CVE, CIS-hardened runtime image compatible with OpenShift's `restricted-v2` SCC (arbitrary non-root UID, GID 0, port `8080`) and a declarative GitOps CI/CD build workflow pushing to `quay.io/pittar-rhdh/drupal-gcds-devportal:latest`.
- **Decision**:
  - Base the root `Containerfile` on **Red Hat Hardened Images** (`registry.access.redhat.com/hi/php:8.5-fpm` and `registry.access.redhat.com/hi/php:8.5-fpm-builder`) using Red Hat's documented multi-stage `dnf5 --installroot` customization pattern.
    - All Drupal `11.5.1` and contributed packages in `composer.lock` support PHP `8.5`.
    - Stage 2 (`app-builder`) runs `composer install --no-dev --optimize-autoloader` with `php-gd` installed so all platform requirements are verified at build time.
    - Stage 3 (`rootfs-builder`) layers only the minimal hardened Hummingbird RPMs needed for an all-in-one port-`8080` Drupal container (`bash`, `coreutils-single`, `php-gd`, `php-intl`, `php-cli`, `httpd`, `mailcap`) onto `hi/php:8.5-fpm`, strips package caches/docs/man pages, and copies the result into `FROM scratch` (no `dnf5` or `composer` in the final runtime image, `USER 65532`).
  - Place declarative GitOps CI/CD manifests in `gitops/cicd/` (plus an OpenShift GitOps `Application` in `gitops/argocd/`) targeting a dedicated `drupal-gcds-cicd` namespace:
    - `ExternalSecret` (`external-secrets.io/v1`) syncs `QUAYIO_DOCKERCFG` from `ClusterSecretStore/doppler` into a `kubernetes.io/dockerconfigjson` Secret (`quay-io-credentials`).
    - OpenShift Pipelines (`tekton.dev/v1`) `Pipeline` (`drupal-gcds-build`) resolves `git-clone` and `buildah` from `openshift-pipelines` via the Tekton `cluster` resolver (replacing deprecated `ClusterTask`) and binds `quay-io-credentials` via Buildah's `dockerconfig` workspace.
- **Alternatives Considered**:
  - *Traditional UBI 9 PHP + HTTPD image*: Larger attack surface and higher baseline CVE count than Red Hat Hardened Images.
  - *Two-container split (`hi/php:8.5-fpm` distroless + `hi/httpd:2.4` sidecar)*: Eliminates shell from PHP-FPM, but requires an extra initContainer/shared volume to serve Drupal's static assets and `.htaccess` from `httpd` and adds deployment complexity; can be adopted later if strict zero-shell distroless compliance is mandated.
- **Consequences**:
  - `scripts/start-server.sh` dynamically resolves `httpd` and `php-fpm` across `/usr/bin` (Hummingbird) and `/usr/sbin` (RHEL 9 Dev Spaces), and `server/php-fpm.conf` sets `systemd_interval = 0` for clean container startup.
  - Triggering builds is manual via `oc create -f gitops/cicd/pipelinerun.yaml` (or OpenShift Console / `tkn`), keeping immutable `PipelineRun` objects out of Argo CD sync drift.

---

## How to Add a New Design Decision

Append a new entry to the Decision Index table and add a section using this template:

```markdown
## ADR-0XX: Short Descriptive Title

- **Status**: Proposed | Accepted | Superseded by ADR-0YY (YYYY-MM-DD)
- **Context**: What problem, constraint, or requirement prompted this decision?
- **Decision**: What are we doing?
- **Alternatives Considered**: What else was evaluated and why wasn't it chosen?
- **Consequences**: Trade-offs, follow-up work, or triggers to revisit later.
```
