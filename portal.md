# External API Developer Portal Plan
**Drupal 11 + GCDS · Red Hat Connectivity Link (RHCL) 1.5 · Red Hat Build of Keycloak (RHBK) 26**

---

## 1. Executive Summary & Vision

The goal is to build a public-facing **External API Developer Portal** using **Drupal 11** with the **Government of Canada Design System (GCDS)** theme, backed by **Red Hat Connectivity Link (RHCL) 1.5** as the API gateway/policy control plane and **Red Hat Build of Keycloak (RHBK) 26** as the identity and OAuth 2.0 authorization server.

### Why This Stack Fits Together

| Layer | Technology | Role |
| --- | --- | --- |
| **External Developer Portal** | **Drupal 11 + GCDS** | Public-facing, bilingual (EN/FR), WCAG-accessible catalog, documentation, onboarding guides, approval workflows, and developer self-service UI. |
| **Identity & OAuth 2.0 Server** | **Red Hat Build of Keycloak 26** | External developer authentication (SSO, self-registration, MFA, Organizations) and OAuth 2.0 / OIDC token issuance (`client_credentials`, `authorization_code` + PKCE) for API consumers. |
| **API Gateway & Policy Plane** | **Red Hat Connectivity Link 1.5** | Kubernetes Gateway API data plane (OpenShift Service Mesh 3.4 / Envoy) with `AuthPolicy` (Authorino), `RateLimitPolicy` (Limitador), `TLSPolicy`, `DNSPolicy`, `APIProduct`/`APIKey` CRDs (`devportal.kuadrant.io`), and GA **MCP Gateway 1.0**. |
| **Provisioning Bridge** *(recommended)* | **Lightweight OpenShift Service** | Thin, auditable internal API between Drupal and OpenShift/RHBK so the internet-facing CMS never holds broad Kubernetes or Keycloak Admin privileges. |

> **Why Drupal + GCDS instead of (or alongside) Red Hat Developer Hub (RHDH)?**
> RHCL 1.5 ships a GA plugin for Red Hat Developer Hub, which is ideal for an **internal** developer portal. For **external** citizens, partners, and third-party developers, Drupal + GCDS provides full Canada.ca / GCDS branding, official-languages content management, public editorial workflows, and strict separation from internal cluster/Backstage systems. Both portals can coexist and read from the same RHCL 1.5 `APIProduct` CRDs as a single source of truth.

---

## 2. High-Level System Architecture

```text
                        EXTERNAL CONSUMERS / DEVELOPERS
                       ┌───────────────────────────────┐
                       │  Browser (Portal)  │ API App  │
                       └─────────┬──────────┴────┬─────┘
                                 │ HTTPS         │ HTTPS + Bearer JWT (or API Key)
                                 ▼               ▼
┌────────────────────────────────────┐   ┌──────────────────────────────────────────┐
│  OpenShift Route / Public Gateway  │   │     RHCL 1.5 API Gateway (Envoy/Istio)   │
│                                    │   │  ┌────────────────────────────────────┐  │
│  ┌──────────────────────────────┐  │   │  │ AuthPolicy (Authorino)             │  │
│  │  Drupal 11 + GCDS Portal     │  │   │  │  - Validates RHBK 26 JWT + claims  │  │
│  │  - Bilingual API Catalog     │  │   │  │  - Or validates APIKey Secrets     │  │
│  │  - OpenAPI / Swagger UI      │  │   │  ├────────────────────────────────────┤  │
│  │  - App & Subscription UI     │  │   │  │ RateLimitPolicy (Limitador)        │  │
│  │  - Approval Workflows        │  │   │  │  - Per-plan / per-client quotas    │  │
│  └──────┬─────────────────┬─────┘  │   │  └─────────────────┬──────────────────┘  │
└─────────┼─────────────────┼────────┘   └────────────────────┼─────────────────────┘
          │ OIDC Login      │ Internal mTLS/Token             │ Authorized Traffic
          ▼                 ▼                                 ▼
┌───────────────────┐  ┌────────────────────────────────┐  ┌────────────────────────┐
│ Red Hat Build of  │  │  Portal Provisioning Bridge    │  │   Backend APIs         │
│ Keycloak 26       │◄─┤  (Go / Node / Quarkus service) │  │   (HTTPRoute /         │
│ - Portal SSO      │  │  - Syncs RHCL APIProduct CRDs  │  │    GRPCRoute /         │
│ - Organizations   │  │  - Provisions RHBK OAuth apps  │  │    MCP Servers)        │
│ - OAuth2 Clients  │  │  - Manages APIKey / Approvals  │  └────────────────────────┘
│ - Scopes & Claims │  │  - Emits audit events          │
└───────────────────┘  └──────────────┬─────────────────┘
                                      │ Least-privilege K8s RBAC
                                      ▼
                       ┌────────────────────────────────┐
                       │  OpenShift / RHCL 1.5 Control  │
                       │  Plane (Kuadrant CRDs)         │
                       │  - APIProduct / APIKey         │
                       │  - AuthPolicy / RateLimitPolicy│
                       │  - HTTPRoute / Gateway         │
                       └────────────────────────────────┘
```

### Separation of Concerns (Important Security Boundary)
Do **not** grant the internet-facing Drupal pod cluster-wide Kubernetes RBAC or Keycloak realm-admin credentials directly. Instead, place a small **Portal Provisioning Bridge** (a stateless internal OpenShift Deployment reachable only from the Drupal namespace via `NetworkPolicy`):
- Drupal authenticates to the Bridge using a scoped service token (or client credentials) and passes the verified Keycloak `sub` / `org_id` of the logged-in developer.
- The Bridge enforces tenancy checks (a user can only view/rotate/revoke credentials belonging to their own user or Keycloak Organization), talks to the Kubernetes API (`devportal.kuadrant.io`) and RHBK 26 Admin REST API, and writes structured audit logs.

---

## 3. API Access Models in RHCL 1.5 + RHBK 26

RHCL 1.5 supports two native API authentication methods via `AuthPolicy` (`kuadrant.io/v1`).

> **RHCL 1.5 Support Note**: Always configure OIDC/JWT authentication using `AuthPolicy` (`kuadrant.io/v1`). Per RHCL 1.5 documentation, the standalone `OIDCPolicy` resource is experimental and unsupported. Likewise, `PlanPolicy` (`extensions.kuadrant.io/v1alpha1`) is **Technology Preview** in RHCL 1.5; for GA production SLAs, enforce tiered quotas via `RateLimitPolicy` (`kuadrant.io/v1`) using CEL predicates over `auth.identity`.

### Model A: OAuth 2.0 / OIDC JWT via RHBK 26 *(Recommended Primary Model)*
Best for external partner APIs, production workloads, and Government of Canada security standards (short-lived signed tokens, standard revocation, fine-grained scopes, no static secrets in cluster etcd).

1. **Developer registers an Application** in Drupal (e.g., *"Partner Payroll Integration"*) and selects one or more APIs + a Usage Tier (`bronze`, `silver`, `gold`).
2. **Approval**: Auto-approved for sandbox/bronze tiers, or routed through a Drupal moderation workflow (notifying the API owner via **GC Notify**) for elevated tiers/production.
3. **Provisioning**: On approval, the Bridge calls the **RHBK 26 Admin REST API**:
   - `POST /admin/realms/{realm}/clients` creates a dedicated confidential OAuth 2.0 client (`serviceAccountsEnabled: true` for `client_credentials`, and/or `standardFlowEnabled: true` + PKCE for user-delegated apps).
   - Attaches per-API **Client Scopes** (e.g., `api:benefits:read`, `api:weather:read`) and custom client attributes/protocol mappers that stamp the JWT with `api_plan` (e.g., `"silver"`), `org_id`, and `app_id`.
   - Returns the `client_id` and `client_secret` **once** to the developer in the portal UI (never stored in plaintext in Drupal's MariaDB).
4. **Runtime Enforcement**:
   - The external app exchanges `client_id` + `client_secret` at RHBK 26's token endpoint (`/realms/{realm}/protocol/openid-connect/token`) for a short-lived JWT.
   - RHCL 1.5's `AuthPolicy` validates the JWT signature against RHBK 26's JWKS (`issuerUrl`), checks required scopes/roles with CEL or OPA Rego, and passes identity claims to Limitador.
   - `RateLimitPolicy` applies tier-specific quotas keyed by `auth.identity.azp` (client ID) or `auth.identity.org_id`.

### Model B: API Keys via RHCL 1.5 `devportal.kuadrant.io` CRDs *(Optional Secondary Model)*
Best for low-friction open data APIs, quickstarts, or sandbox tiers where external consumers expect a simple `Authorization: APIKEY <key>` header.

- RHCL 1.5 provides native CRDs with built-in secret isolation:
  - **`APIProduct`** (in the API owner's namespace): Wraps an `HTTPRoute` with business metadata, OpenAPI link, `publishStatus: Published`, and `approvalMode: Automatic | Manual`.
  - **`APIKey`** + **`Secret`** (in the consumer/portal namespace): Created by the Bridge when a developer requests a key.
  - **`APIKeyRequest`** (controller-managed shadow resource in the owner's namespace): Allows API owners to review requests **without ever reading the API key value**.
  - **`APIKeyApproval`** (in the owner's namespace): Approves/rejects the request; the RHCL controller then reconciles the enforcement `Secret` into the Kuadrant/Authorino namespace automatically.

### Recommendation: Hybrid Catalog, OAuth 2.0 First
Use **Model A (RHBK 26 OAuth 2.0 / JWT)** as the default for all production and partner APIs, and optionally allow **Model B (RHCL `APIKey`)** for public/open-data sandbox APIs. Because `APIProduct.status` in RHCL 1.5 surfaces the discovered authentication scheme (JWT issuer/token endpoint vs. API Key), Drupal can automatically render the right "Request Access" flow per API!

---

## 4. Red Hat Build of Keycloak 26 Design

### Realm & Identity Strategy
Use a dedicated realm (e.g., `external-api-portal`) separate from internal employee/OpenShift admin realms:

- **Portal Login (OIDC Client `drupal-portal`)**:
  - Confidential OIDC client using Authorization Code Flow + PKCE.
  - Self-registration enabled (with email verification, strong password policy, and optional WebAuthn / TOTP MFA).
  - Supports **Identity Brokering** (e.g., GCKey, Sign-In Canada, GitHub, or partner SAML/OIDC IdPs) so external developers can bring existing identities.
  - Bilingual (EN/FR) Keycloak login theme aligned with GCDS branding.
- **Keycloak 26 Organizations** *(major RHBK 26 capability)*:
  - Group external developers into **Organizations** (e.g., provincial agencies, vendor partners, municipal teams).
  - Allows multiple developers within the same partner organization to share visibility into their organization's API Applications, rotate credentials if a team member leaves, and share org-level rate limits (`org_id` JWT claim).
- **Per-API Client Scopes & Token Claims**:
  - Create one Keycloak Client Scope per API product/capability (e.g., `api:registry:read`, `api:registry:write`).
  - Use a Protocol Mapper on consumer clients to emit clean, gateway-ready claims:
    ```json
    {
      "sub": "service-account-partner-app-123",
      "azp": "partner-app-123",
      "scope": "api:registry:read",
      "api_plan": "silver",
      "org_id": "org-ontario-health"
    }
    ```
- **Bridge Service Account (`portal-provisioner`)**:
  - Dedicated confidential client granted only the minimal `realm-management` roles needed to manage consumer clients (`manage-clients`, `view-clients`, `query-clients`) — never `realm-admin` across other realms.

---

## 5. RHCL 1.5 Policy & CRD Blueprints

API teams publish APIs declaratively via GitOps (OpenShift GitOps / Argo CD). The Portal Provisioning Bridge watches `APIProduct` CRDs (`publishStatus: Published`) and syncs catalog entries into Drupal.

### 5.1 `AuthPolicy` (`kuadrant.io/v1`) — RHBK 26 JWT Validation + Scope Enforcement
```yaml
apiVersion: kuadrant.io/v1
kind: AuthPolicy
metadata:
  name: registry-api-auth
  namespace: api-registry
spec:
  targetRef:
    group: gateway.networking.k8s.io
    kind: HTTPRoute
    name: registry-api
  rules:
    authentication:
      keycloak-jwt:
        jwt:
          issuerUrl: https://sso.example.gc.ca/realms/external-api-portal
    authorization:
      require-api-scope:
        patternMatching:
          patterns:
            - predicate: >
                has(auth.identity.scope) &&
                auth.identity.scope.split(' ').exists(s, s == 'api:registry:read')
    response:
      unauthenticated:
        code: 401
        body:
          value: '{"error":"unauthorized","message":"Valid Bearer token required."}'
      unauthorized:
        code: 403
        body:
          value: '{"error":"forbidden","message":"Missing required scope api:registry:read."}'
```

### 5.2 `RateLimitPolicy` (`kuadrant.io/v1`, GA) — Tiered Quotas by JWT Claim
```yaml
apiVersion: kuadrant.io/v1
kind: RateLimitPolicy
metadata:
  name: registry-api-limits
  namespace: api-registry
spec:
  targetRef:
    group: gateway.networking.k8s.io
    kind: HTTPRoute
    name: registry-api
  limits:
    gold-tier:
      rates:
        - limit: 1000
          window: 1m
      when:
        - predicate: 'has(auth.identity.api_plan) && auth.identity.api_plan == "gold"'
      counters:
        - expression: auth.identity.azp
    silver-tier:
      rates:
        - limit: 250
          window: 1m
      when:
        - predicate: 'has(auth.identity.api_plan) && auth.identity.api_plan == "silver"'
      counters:
        - expression: auth.identity.azp
    bronze-default:
      rates:
        - limit: 60
          window: 1m
      when:
        - predicate: '!has(auth.identity.api_plan) || auth.identity.api_plan == "bronze"'
      counters:
        - expression: auth.identity.azp
```

*(Note: Once `PlanPolicy` graduates from Technology Preview to GA, the limits above can optionally be simplified into a `PlanPolicy` CR referencing the same CEL predicates.)*

### 5.3 Future-Ready: RHCL 1.5 MCP Gateway 1.0 (GA)
Because RHCL 1.5 includes **MCP Gateway 1.0 (GA)** with the same RHBK 26 `AuthPolicy` pattern (`/.well-known/oauth-protected-resource` + `resource_access` tool-level RBAC), the same Drupal catalog can later add an **"AI / MCP Servers"** product type alongside REST (`HTTPRoute`) and gRPC (`GRPCRoute`) APIs without changing identity or gateway infrastructure.

---

## 6. Drupal 11 + GCDS Portal Architecture

### 6.1 Information Architecture (Content Types & Entities)

| Drupal Entity / Type | Purpose | Source of Truth |
| --- | --- | --- |
| **`api_product`** (Content Type) | Public catalog listing: EN/FR summary, category/department taxonomy, lifecycle status (`Alpha`, `Beta`, `GA`, `Deprecated`), authentication type (`OAuth 2.0` / `API Key`), available tiers, OpenAPI 3.x spec file/URL, Gateway endpoint URL, SLA/support contact. | Synced from RHCL `APIProduct` CRDs + enriched editorially in Drupal (bilingual docs, use cases). |
| **`developer_app`** (Custom Entity) | Represents a consumer application registered by an external user/org: App name, description, owner (`uid` / Keycloak `org_id`), Keycloak `client_id` (metadata only — **no secret stored**), environment (`sandbox` / `production`), status (`active` / `revoked`). | Provisioning Bridge / RHBK 26 (cached metadata in Drupal). |
| **`api_subscription`** (Custom Entity) | Links a `developer_app` to an `api_product` and requested tier (`bronze`/`silver`/`gold`), tracks approval workflow state (`pending`, `approved`, `rejected`, `revoked`), justification, approver, and timestamps. | Drupal workflow + Bridge reconciliation. |
| **`guide` / `release_note`** (Content Types) | Quickstart tutorials (cURL, Python, JS/TS OAuth2 examples), changelog, deprecation notices, terms of use. | Authored in Drupal (bilingual EN/FR). |

### 6.2 Drupal 11 Module Stack

All contributed modules listed below have verified Drupal 11 support:

- **Theme & GC Compliance**:
  - `drupal/gcds` (`^1.0`, installed) + custom **GCDS subtheme** (`web/themes/custom/gcds_portal`) for catalog cards, tier badges, status pills, and "My Apps" dashboard layouts using GCDS Web Components (`<gcds-card>`, `<gcds-details>`, `<gcds-notice>`, `<gcds-stepper>`).
  - Core Multilingual modules: `language`, `locale`, `content_translation`, `config_translation` (+ `drupal/translatable_menu_link_uri` for translated footer/header links).
- **Authentication (RHBK 26 SSO)**:
  - `drupal/openid_connect` (`^1.7` stable generic OIDC, or `^3.0@alpha` + `drupal/keycloak:^2.2` for Keycloak-specific single sign-out, group-to-role mapping, and language sync).
  - Maps Keycloak roles (e.g., `api_developer`, `api_owner`, `portal_admin`) to Drupal roles automatically on login.
- **Interactive API Documentation**:
  - `drupal/swagger_ui_formatter` (`^4.4`, Drupal 11 compatible) on the `api_product` OpenAPI File/Link field — supports OAuth 2.0 "Authorize" button wired directly to RHBK 26 so developers can test APIs live in the browser.
  - Provide a clean downloadable OpenAPI YAML/JSON link and GCDS-styled summary table alongside Swagger UI to ensure full WCAG 2.1 AA accessibility compliance.
- **Workflows, Notifications, & Secrets**:
  - Core `workflows` + `content_moderation` for API publishing & subscription approval queues.
  - `drupal/message_gcnotify` (recommended on the GCDS project page) to send Government of Canada **GC Notify** emails on subscription request, approval/rejection, and credential rotation/expiry.
  - `drupal/key` to source Drupal's own OIDC client secret and Bridge credentials from environment variables / mounted OpenShift Secrets rather than the database.
- **Custom Module (`web/modules/custom/rhcl_portal`)**:
  - `BridgeClient` service (Guzzle HTTP client to the internal Portal Provisioning Bridge).
  - `CatalogSync` service + Drush command (`drush rhcl:sync`) / cron job / webhook receiver to synchronize published RHCL `APIProduct` CRDs into `api_product` nodes without overwriting bilingual editorial fields.
  - Self-service **"My Applications"** dashboard (`/my-apps`): create app, request API subscription, view `client_id` / token endpoint / code snippets, one-time secret reveal modal, rotate secret, revoke access.
  - **"API Owner Approvals"** dashboard (`/admin/api-approvals`): review pending subscriptions, approve/reject with reason (triggers Bridge provisioning + GC Notify email).
  - Optional **"Usage & Quota"** panel: queries Prometheus/Thanos via the Bridge (scoped strictly to the developer's `client_id` / `org_id`) to display call volume, 4xx/5xx error rate, and rate-limit headroom.

---

## 7. End-to-End Developer & API Owner Journeys

### Journey 1: API Owner Publishes an API
1. API team deploys their service + `HTTPRoute` + `AuthPolicy` + `RateLimitPolicy` + `APIProduct` (`publishStatus: Published`, pointing to their OpenAPI spec) via GitOps.
2. Provisioning Bridge detects the `APIProduct` and notifies (or is polled by) Drupal's `rhcl_portal` sync job.
3. Drupal creates/updates a draft or published `api_product` node with the technical spec, endpoint URL, auth method, and tiers.
4. Content/API owner adds bilingual EN/FR descriptions, usage examples, and publishes it in the catalog.

### Journey 2: External Developer Discovers & Signs Up for an API
1. External developer browses the public bilingual catalog at `https://api-portal.example.gc.ca` (no login required to read docs & OpenAPI specs).
2. Developer clicks **Sign In / Register**, authenticates via **RHBK 26** (creating an account or signing in under their Organization), and returns to Drupal with an active session.
3. Developer navigates to **My Applications -> Create Application**, selects target API(s) and a tier (e.g., `bronze` sandbox).
4. If `approvalMode: Automatic` (sandbox/bronze):
   - Drupal calls the Bridge -> Bridge creates the RHBK 26 OAuth client (with appropriate scopes & `api_plan` claim) or RHCL `APIKey`.
   - Portal displays the credentials **once** along with a copy-ready `curl` command to fetch a token and call the RHCL Gateway.
5. If `approvalMode: Manual` (production / elevated tier):
   - Subscription enters `Pending Approval`; GC Notify emails the API owner.
   - API owner approves in Drupal -> Bridge provisions/upgrades the RHBK client scopes/plan claim -> GC Notify emails the developer that access is live.

### Journey 3: Credential Rotation & Revocation
- Developer clicks **Rotate Secret** in Drupal -> Bridge triggers `POST /admin/realms/{realm}/clients/{uuid}/client-secret` in RHBK 26 (or rotates the `APIKey` Secret in RHCL) -> old secret invalidated, new secret shown once, audit event logged.
- API owner or security admin clicks **Revoke** -> Bridge disables/deletes the RHBK client (or removes the API scope / deletes the `APIKey` CR). Existing JWTs expire within minutes (keep access token TTL short, e.g., 5–15 minutes).

---

## 8. Security, Accessibility, & OpenShift Production Readiness

- **Zero Secrets in Drupal Database**: Never store RHBK `client_secret` values or RHCL API keys in Drupal fields or MariaDB. Display generated secrets once in an uncached HTTP response (`Cache-Control: no-store`).
- **Short-Lived Access Tokens**: Configure RHBK 26 access token lifespan to 5–15 minutes for `client_credentials` clients so scope/tier revocations take effect quickly without requiring gateway introspection on every call.
- **CORS & Try-It-Out**: Configure CORS headers on the RHCL 1.5 `HTTPRoute` (or gateway filter) explicitly allowing the Drupal portal origin so Swagger UI's browser-based "Try It Out" works cleanly.
- **OpenShift Deployment Architecture for Drupal**:
  - Build a multi-stage RHEL 9 / UBI 9 `Containerfile` reusing `server/httpd.conf`, `server/php-fpm.conf`, and `scripts/start-server.sh --foreground`.
  - Run as non-root arbitrary UID (`restricted-v2` SCC), port `8080`, with `readinessProbe` / `livenessProbe` on `/`.
  - Externalize `DB_*`, `DRUPAL_HASH_SALT`, OIDC client credentials, and Bridge token into OpenShift `Secret`s.
  - For multi-replica HA: back `web/sites/default/files` with an `RWX` PVC or S3-compatible object storage (`drupal/s3fs`), and add Redis (`drupal/redis`) for shared Drupal cache/locks.
  - Enforce OpenShift `NetworkPolicy` so only the Ingress Controller can reach Drupal, and only Drupal can reach MariaDB and the Portal Provisioning Bridge.
- **Official Languages & WCAG 2.1 AA**:
  - Maintain full EN/FR translation parity across Drupal UI, API catalog descriptions, GC Notify templates, and RHBK 26 login screens.
  - Test Swagger UI + custom GCDS forms with automated accessibility checks (axe / Pa11y) and keyboard-only navigation.

---

## 9. Phased Implementation Roadmap

### Phase 0: Containerize & Deploy Baseline Drupal + GCDS to OpenShift
- [ ] Add a RHEL 9 / UBI 9 `Containerfile` using existing `server/` and `scripts/start-server.sh --foreground`.
- [ ] Create OpenShift manifests (Kustomize or Helm): `Deployment`, `Service`, `Route`/`HTTPRoute`, `Secret`s, MariaDB (or managed DB), and PVC.
- [ ] Enable bilingual EN/FR modules (`language`, `locale`, `content_translation`, `config_translation`) and create the custom GCDS subtheme (`web/themes/custom/gcds_portal`).

### Phase 1: RHBK 26 SSO & Read-Only API Discovery Catalog
- [ ] Configure the `external-api-portal` realm and `drupal-portal` OIDC client in RHBK 26.
- [ ] Install and configure `drupal/openid_connect` (and optionally `drupal/keycloak`) in Drupal for external developer login and role mapping.
- [ ] Create the `api_product` content type and install `drupal/swagger_ui_formatter` for interactive OpenAPI rendering.
- [ ] Deploy a sample backend API behind RHCL 1.5 (`Gateway` + `HTTPRoute` + `AuthPolicy` + `RateLimitPolicy` + `APIProduct`) and validate end-to-end token-based calls.

### Phase 2: Provisioning Bridge & Self-Service API Sign-Up
- [ ] Build and deploy the lightweight **Portal Provisioning Bridge** (Go, Node.js, or Quarkus) with least-privilege Kubernetes RBAC (`api-catalog-browser` + consumer namespace `APIKey`/`Secret` permissions) and RHBK 26 `manage-clients` scope.
- [ ] Build the `rhcl_portal` custom Drupal module:
  - Automated `APIProduct` -> Drupal catalog sync.
  - **My Applications** UI for creating apps, subscribing to APIs (auto-approved sandbox tier), one-time credential reveal, secret rotation, and revocation.
- [ ] Wire Swagger UI OAuth 2.0 "Authorize" to RHBK 26 + CORS on RHCL 1.5 `HTTPRoute`.

### Phase 3: Governance, Approvals, & Observability
- [ ] Add manual approval workflows for production/elevated tiers (`api_subscription` entity + API Owner queue).
- [ ] Integrate **GC Notify** (`drupal/message_gcnotify`) for bilingual email notifications.
- [ ] Enable **Keycloak 26 Organizations** so external partner teams can manage shared applications.
- [ ] Expose per-app usage & rate-limit metrics in the portal via Prometheus/Thanos queries through the Bridge.

### Phase 4: Production Hardening & Expansion
- [ ] Security review (pen test of external portal, `NetworkPolicy`, rate-limiting the portal login/registration endpoints, secret-handling audit).
- [ ] Full EN/FR translation & WCAG 2.1 AA accessibility audit.
- [ ] *(Optional)* Extend the catalog to discover and govern **MCP Servers** exposed via **RHCL 1.5 MCP Gateway 1.0 (GA)**.
