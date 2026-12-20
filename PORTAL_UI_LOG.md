# RHCL Developer Portal — UI Prototype Progress Log

This document tracks the design, Drupal 11 implementation, and verification of the **Red Hat Connectivity Link (RHCL) External API Developer Portal** UI mock-up, guided by `portal.md`.

---

> **See also**: `DESIGN_DECISIONS.md` for the living Architecture & Design Decisions log (ADRs) covering GCDS, theme-agnosticism, RHCL 1.5, Keycloak OIDC, and the Provisioning Bridge boundary.

## 1. Milestone Scope (Phase 1A: Theme-Agnostic UI Mock-up)

Goals for this initial milestone:
1. **Theme-agnostic Drupal module**: Build the portal as a standalone custom module (`web/modules/custom/rhcl_portal`) with **zero dependency on GCDS** (or any specific theme), so any Drupal 10.3+/11 site can install it regardless of theme.
2. **Public site & public API discovery; Keycloak login required on sign-up**:
   - The main Drupal site landing page (**Home**) and supporting sections (**About**, **Projects**) are public and link into the **Developer Portal**.
   - The **Developer Portal** (`/developer-portal`) and individual API documentation pages (`/developer-portal/apis/{slug}`) are also **public**—anyone can search, browse, compare tiers, and read quickstart snippets without logging in.
   - Authentication via **Red Hat Build of Keycloak (RHBK 26)** is required only when a developer wants to **sign up / request access for an API** or manage applications under **My Applications** (`/developer-portal/my-apps`).
3. **Mocked API Discovery & Sign-Up UX**: Provide an interactive API catalog, API detail + mock access request flow (demonstrating both RHBK 26 OAuth 2.0/JWT and RHCL `APIKey` models, auto-approved sandbox one-time secret reveal, and manual approval queues), and a **My Applications** dashboard backed by mock data shaped for the future Portal Provisioning Bridge microservice.
4. **Running in Drupal**: Enable the module, hook it into the site navigation alongside Home / About / Projects, and run it live on Apache + PHP-FPM (port `8080`) with the GCDS theme active.

---

## 2. Key Architectural Decisions

### Why a Standalone Custom Module (Not a Theme)
In Drupal, **modules** own functionality, routes, data models, and default templates, while **themes** control site-wide branding (header, footer, typography, colors). Putting the entire Developer Portal in `web/modules/custom/rhcl_portal`:
- Lets anyone drop `rhcl_portal` into another Drupal instance running **GCDS, Olivero, Bootstrap, Gin, Claro, Stark, or a custom theme** and immediately get a working portal at `/developer-portal`.
- Keeps `rhcl_portal.info.yml` free of any theme dependency and avoids taking over the host site's Home / About / Projects pages.
- Allows any downstream site theme to optionally override individual Twig templates (e.g., `rhcl-portal-catalog.html.twig`) or override `--rhcl-*` CSS custom properties without touching module code.

### Theme-Agnostic Styling with Automatic GCDS Inheritance
All styles in `css/rhcl-portal.css` are strictly scoped under `.rhcl-portal` and driven by CSS custom properties:
```css
.rhcl-portal {
  --rhcl-font-body: var(--gcds-font-families-body, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif);
  --rhcl-primary: var(--gcds-button-primary-default-background, #26374a);
  --rhcl-link: var(--gcds-link-default, #284162);
  /* ... */
}
```
- **When GCDS is active** (this repo): The portal automatically inherits GCDS fonts, Government of Canada primary navy (`#26374a`), link blues, focus outlines, and border radii.
- **When another theme is active**: The `var(--gcds-..., fallback)` tokens fall back to clean, WCAG 2.1 AA high-contrast defaults.
- Inline portal forms carry `.ge-form-reset` so GCDS's global form stylesheet does not stretch compact horizontal search/filter bars, while remaining a no-op on non-GCDS themes.

### Clean Seam for the Future Microservice (`ApiCatalogProviderInterface`)
Instead of hardcoding mock arrays inside the controller, all catalog and application data flows through `Drupal\rhcl_portal\Catalog\ApiCatalogProviderInterface`, registered in `rhcl_portal.services.yml`:
- **Today**: `rhcl_portal.catalog_provider` points to `MockApiCatalogProvider` (7 mocked RHCL 1.5 APIs across REST, gRPC, and MCP Gateway 1.0, plus 2 mock developer applications).
- **Later (Phase 2)**: Implement `BridgeApiCatalogProvider implements ApiCatalogProviderInterface` (calling the OpenShift Portal Provisioning Bridge over HTTP) and swap the service class in `rhcl_portal.services.yml`. Controllers, Twig templates, CSS, and JS remain unchanged.

### Public Discovery + Simulated Keycloak (RHBK 26) Sign-In on API Sign-Up
- By default, visitors arrive in **Public Browse Mode** (signed out):
  - `/`, `/about`, `/projects`, `/developer-portal`, and `/developer-portal/apis/{slug}` are all publicly accessible.
  - On `/developer-portal/apis/{slug}`, the **Request API Access** sidebar displays a **Keycloak Sign-In Required** prompt instead of the subscription form.
  - Visiting `/developer-portal/my-apps` displays the full **Keycloak Sign-In Gate**.
- Clicking **Sign in with Keycloak (Mock)** signs into a simulated Keycloak session (`Alex Tremblay`, Organization `Ontario Health Digital` / `org-ontario-health`, Realm `external-api-portal`) and returns to the page you came from (for example, directly back to `/developer-portal/apis/registry-api#request-access` with the Request API Access form unlocked, or `/developer-portal/my-apps`).
- When real RHBK 26 OIDC login (`drupal/openid_connect` / `drupal/keycloak`) is wired up in the next phase, the preview session check will be replaced by Drupal's real `$this->currentUser()->isAuthenticated()` check and Keycloak OIDC login links.

---

## 3. Drupal 11 Module Structure (`web/modules/custom/rhcl_portal/`)

For quick orientation if you are new to Drupal, here is what each file in the module does:

| File | Drupal Role |
| --- | --- |
| `rhcl_portal.info.yml` | Declares the module name, description, and Drupal `^10.3 \|\| ^11` compatibility. |
| `rhcl_portal.routing.yml` | Maps URL paths (`/developer-portal`, `/developer-portal/apis/{slug}`, `/developer-portal/my-apps`, `/developer-portal/sign-in`, `/developer-portal/preview-auth/{state}`) to PHP controller methods and page titles. |
| `rhcl_portal.links.menu.yml` | Registers a single top-level **Developer Portal** link in Drupal's standard `main` menu (automatically rendered in `<gcds-top-nav>` in GCDS, or the standard nav bar in any other theme). |
| `rhcl_portal.services.yml` | Dependency-injection container wiring for `rhcl_portal.catalog_provider`. |
| `rhcl_portal.libraries.yml` | Bundles `css/rhcl-portal.css` and `js/rhcl-portal.js` (with `core/drupal` and `core/once`) so Drupal loads and aggregates them only on portal pages. |
| `rhcl_portal.module` | Implements `hook_theme()` to register the module's Twig templates and their variables. |
| `src/Catalog/ApiCatalogProviderInterface.php` | Service interface defining how catalog, detail, and application metadata is fetched. |
| `src/Catalog/MockApiCatalogProvider.php` | Mock RHCL 1.5 `APIProduct` catalog + RHBK 26 org/apps provider. |
| `src/Controller/DeveloperPortalController.php` | Serves public catalog/detail pages, gates My Applications behind login, and handles the mock Keycloak sign-in/sign-out preview toggle with safe return redirects. |
| `templates/_portal-chrome.html.twig` | Shared portal sub-nav (`Discover APIs`, `My Applications`), Public Browse / Signed-In user badge, and mock preview notice. |
| `templates/rhcl-portal-catalog.html.twig` | Public **Discover APIs** page: summary metrics, live search + 4 facet filters, responsive card grid, and empty state. |
| `templates/rhcl-portal-api-detail.html.twig` | Public **API Detail** page: gateway URL + copy button, RHCL CRD metadata, usage tiers table, operations/OpenAPI preview table, cURL/Python/JS quickstart tabs, and the **Request API Access** sidebar (shows Keycloak sign-in prompt when signed out, interactive subscription form when signed in). |
| `templates/rhcl-portal-my-apps.html.twig` | Protected **My Applications** page: Keycloak Organization header, application cards, subscription status table, mock **Register Application** form, and mock **Rotate Secret** one-time reveal. |
| `templates/rhcl-portal-sign-in.html.twig` | **Keycloak Sign-In Gate** preview page. |
| `css/rhcl-portal.css` | Theme-agnostic scoped styles with GCDS CSS variable inheritance. |
| `js/rhcl-portal.js` | Vanilla JS (`Drupal.behaviors`) for live catalog filtering, copy-to-clipboard, code snippet tabs, and mock subscription/app/rotation flows. |

---

## 4. Site Pages & Navigation (Outside the Reusable Module)

To give this Drupal + GCDS site a proper public home page alongside the Developer Portal (without coupling the reusable `rhcl_portal` module to site-specific pages):
- Added `scripts/seed-site-pages.php` (also called from `scripts/setup-drupal.sh` on fresh workspace installs) to idempotently create three public `Basic page` nodes using GCDS layout cards:
  - **Home** (`/` / `/home`, `node/1`, set as `system.site: page.front`): Public landing page with GCDS cards linking to **About**, **Projects**, and **Developer Portal**, plus a notice explaining that discovery is public and login is only needed when requesting credentials.
  - **About** (`/about`, `node/2`): Platform overview covering Drupal 11 + GCDS, the theme-agnostic `rhcl_portal` module, RHCL 1.5, and RHBK 26.
  - **Projects** (`/projects`, `node/3`): Public showcase of sample digital initiatives with links straight to their APIs in the Developer Portal.
- Placed Drupal's `system_menu_block:main` in GCDS's `gcds_header_menu` region (`config/sync/block.block.gcds_main_menu.yml`), rendering the top navigation as:
  `Home` (home slot) · `About` · `Projects` · `Developer Portal`

---

## 5. What You Can Preview Right Now

| URL | Access | What It Shows |
| --- | --- | --- |
| `/` (`/home`) | Public | GCDS **Home** landing page linking to About, Projects, and the Developer Portal. |
| `/about` | Public | **About** page describing the Drupal + GCDS + RHCL + Keycloak architecture. |
| `/projects` | Public | **Projects** page showcasing sample initiatives with direct links to API docs. |
| `/developer-portal` | Public | **Discover APIs** catalog with 7 mocked RHCL 1.5 APIs (REST, gRPC, MCP Gateway), live search, and category/auth/lifecycle/protocol filters. |
| `/developer-portal/apis/registry-api` | Public docs; login to sign up | **OAuth 2.0 / JWT** API detail page. Browsing is public; the **Request API Access** sidebar prompts for Keycloak login and unlocks the mock subscription form once signed in. |
| `/developer-portal/apis/weather-alerts-api` | Public docs; login to sign up | **RHCL API Key** open-data API detail page with instant Bronze `APIKey` mock provisioning after sign-in. |
| `/developer-portal/apis/knowledge-search-mcp` | Public docs; login to sign up | **MCP Gateway 1.0** AI tool-level API preview aligned with RHCL 1.5. |
| `/developer-portal/my-apps` | Login required | Redirects anonymous visitors to the **Keycloak Sign-In Gate**; once signed in, displays **My Applications** for `Ontario Health Digital`. |
| `/developer-portal/sign-in` | Public | Direct preview of the **Keycloak (RHBK 26) Sign-In Gate**. |

---

## 6. Revision Log & Verification Results

### Revision 1 (Initial UI Mock-up)
- Created `web/modules/custom/rhcl_portal` with `ApiCatalogProviderInterface`, `MockApiCatalogProvider`, `DeveloperPortalController`, Twig templates, scoped CSS, and vanilla JS.
- Verified HTTP 200 on all portal routes, HTTP 404 on unknown slugs, clean CSS/JS aggregation, and 0 errors in `drush core:requirements`.

### Revision 2 (Public Home/About/Projects + Public Portal, Login Only on Sign-Up)
- Added `scripts/seed-site-pages.php` and seeded public **Home** (`/home`), **About** (`/about`), and **Projects** (`/projects`) pages, updating `system.site: page.front` to `/node/1` and `main` menu to `Home | About | Projects | Developer Portal`.
- Simplified `rhcl_portal.links.menu.yml` to contribute only the top-level **Developer Portal** link (keeping **My Applications** inside the portal sub-navigation bar).
- Switched default preview auth state to **public (signed out)** so `/developer-portal` and `/developer-portal/apis/{slug}` are publicly browseable; gated **Request API Access** (inline sidebar prompt with return redirect) and **My Applications** behind Keycloak login.
- Exported updated config to `config/sync/` and updated `scripts/setup-drupal.sh`.
- Verified:
  - `GET /`, `/about`, `/projects`, `/developer-portal`, `/developer-portal/apis/registry-api`, `/developer-portal/my-apps`, `/developer-portal/sign-in` -> all `HTTP 200 OK`.
  - `<gcds-top-nav>` renders `Home`, `About`, `Projects`, `Developer Portal`.
  - Anonymous `GET /developer-portal/apis/registry-api` shows public docs + `rhcl-portal__login-prompt` (no subscribe form).
  - Anonymous `GET /developer-portal/my-apps` renders the Keycloak Sign-In Gate (`data-rhcl-sign-in`).
  - Mock sign-in via `/developer-portal/preview-auth/in?return=/developer-portal/apis/registry-api` returns directly to the API page with `data-rhcl-subscribe-form` unlocked and enables `/developer-portal/my-apps` (`data-rhcl-my-apps`).

### Revision 3 (Phase 1B — Real Keycloak Login via `drupal/openid_connect:^1.7`)
- Installed and enabled `drupal/openid_connect` (`1.7.0`, Drupal 11 compatible).
- Configured `openid_connect.settings` (`config/sync/openid_connect.settings.yml`):
  - `always_save_userinfo: true`
  - `connect_existing_users: true`
  - `override_registration_settings: true` (auto-provisions Drupal accounts on first Keycloak login)
  - `user_login_display: below` (shows "Log in with Keycloak" below local admin login on `/user/login`)
- Added environment-driven Keycloak configuration in `web/sites/default/settings.php` (`KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_ID`, `KEYCLOAK_CLIENT_SECRET`, optional `KEYCLOAK_TLS_VERIFY=0`) so secrets stay out of Git and `config/sync/`.
- Replaced simulated preview auth in `rhcl_portal` with **real Drupal + OpenID Connect authentication**:
  - Added `/developer-portal/login` (`DeveloperPortalController::login()`) which preserves `?return=/developer-portal/...` in `$_SESSION['openid_connect_destination']` and initiates the `openid_connect` redirect to Keycloak (`openid email profile` scopes).
  - Relabeled the `generic` OIDC client plugin to **"Keycloak"** via `rhcl_portal_openid_connect_client_info_alter()`.
  - Added `rhcl_portal_openid_connect_post_authorize()` to capture Keycloak profile/organization claims (`sub`, `name`, `email`, `organization`, `org_id`) into Drupal's `user.data` store.
  - Updated all portal templates to use real `$this->currentUser()->isAuthenticated()`, display real user identity + `/user/logout`, and show a helpful Keycloak setup card (with copyable Valid Redirect URI `/openid-connect/generic`) on `/developer-portal/sign-in` until Keycloak credentials are provided.
- Verified:
  - All public routes (`/`, `/about`, `/projects`, `/developer-portal`, `/developer-portal/apis/*`) return `HTTP 200 OK` anonymously.
  - `/developer-portal/sign-in` renders the exact HTTPS Redirect URI (`https://<host>/openid-connect/generic`) behind reverse-proxy headers.
  - Connected `web/sites/default/settings.local.php` (git-ignored, `chmod 0600`) to `https://keycloak.apps.prime.pitt.ca` realm `homelab` (client `drupal`, publicly trusted TLS cert).
  - Verified OIDC discovery (`/.well-known/openid-configuration`), `GET /developer-portal/login` -> `HTTP 302` redirect to Keycloak, and live Keycloak response `HTTP 200` (`<title>Sign in to homelab</title>`) accepting `redirect_uri=https://admin-drupal-gcds-http-drupal.apps.prime.pitt.ca/openid-connect/generic`.

### Revision 4 (Phase 2A — Live Quarkus `portalapi` Bridge & vLLM Model Support, 2026-12-20)
- Built Slices 1 & 2 of the Quarkus Portal Provisioning Bridge in `/projects/portalapi` (dev mode on port `8081`, 11/11 tests passing):
  - Label-driven OpenShift namespace discovery (`portal.rhcl.io/external-catalog=true`, **ADR-011**) with least-privilege RBAC manifests in `/projects/portalapi/manifests/rbac/` (including `namespace.yaml` for the required `rhcl-portal` consumer namespace) and reference manifests in `/projects/portalapi/manifests/example/`.
  - Live `APIProduct` + `HTTPRoute`/`GRPCRoute` + `AuthPolicy` + `RateLimitPolicy` + `TokenRateLimitPolicy` + `PlanPolicy` correlation supporting both standard REST APIs and vLLM/LLM models.
  - Self-service RHCL `APIKey` provisioning, listing, key rotation, and revocation with per-org tenancy enforcement, audit logging, and `Cache-Control: no-store`.
- Wired Drupal `rhcl_portal` to `portalapi`:
  - Added `$settings['rhcl_portal']` in `web/sites/default/settings.php` (`RHCL_BRIDGE_URL`, optional `RHCL_BRIDGE_TOKEN`, `RHCL_BRIDGE_TIMEOUT`; defaults to `http://127.0.0.1:8081` in Dev Spaces).
  - Implemented `BridgeApiCatalogProvider` + `BridgeApiException` and swapped `rhcl_portal.catalog_provider` in `rhcl_portal.services.yml`.
  - Added authenticated, CSRF-protected Drupal backend proxy routes (`/developer-portal/api/subscriptions`, `/rotate`, `/revoke`, delete app) with `Cache-Control: no-store`.
  - Updated Twig templates and `js/rhcl-portal.js` for live Bridge status banners, vLLM model metadata (`model_id`, `capabilities`), combined request + token tier quotas, and OpenAI SDK quickstart snippets (`cURL`, Python `openai`, JS `openai`).
- Verified end-to-end against live OpenShift (`inference-demo/rhaiis-gemma4`):
  - Labeled `inference-demo` with `portal.rhcl.io/external-catalog=true` and created consumer namespace `rhcl-portal`.
  - Confirmed `/developer-portal` and `/developer-portal/apis/rhaiis-gemma4` render `Gemma 4 Inference API` (`gemma-4-E2B-it`) live.
  - Requested an API key through Drupal -> `APIKey` created in `rhcl-portal` -> RHCL controller created `APIKeyRequest` in `inference-demo` -> approved -> verified `HTTP 401` unauthenticated vs. `HTTP 200` on `GET /v1/models` and `POST /v1/chat/completions` (`"Hello there!"`).

### Testing Theme-Agnosticism
To verify the `rhcl_portal` module renders cleanly on another Drupal theme at any time:
1. Sign in to Drupal admin (`/user/login`, local dev credentials `admin` / `admin`).
2. Go to **Appearance** (`/admin/appearance`), install/set another theme (e.g., **Olivero** or **Stark**) as default, and revisit `/developer-portal`.
3. Switch default back to **GCDS** when done.

---

## 7. Next Steps (Aligned with `portal.md` & `/projects/portalapi/TASKS.md`)

- [x] **Phase 1B — Real Keycloak (RHBK 26) SSO**: Installed `drupal/openid_connect:^1.7`, wired `/developer-portal/login`, `settings.php` env-var overrides + `settings.local.php`, and live-verified end-to-end SSO login against `https://keycloak.apps.prime.pitt.ca` (`homelab` realm).
- [x] **Phase 2A — Live `portalapi` Catalog + RHCL `APIKey` Sign-Up (incl. vLLM Models)**: Implemented `portalapi` discovery & `APIKey` lifecycle + `BridgeApiCatalogProvider` in Drupal; verified end-to-end against live `inference-demo/rhaiis-gemma4`.
- [ ] **Phase 2B — Keycloak OAuth 2.0 Provisioning (`portalapi` Slice 3)**: Add `quarkus-keycloak-admin-rest-client` and `ProvisioningOrchestrator` in `portalapi` to provision/rotate/revoke RHBK 26 `client_credentials` apps for OAuth 2.0 `APIProduct`s.
- [ ] **Phase 2C — Secure Bridge & OpenShift Deployment (`portalapi` Slice 4)**: Protect `portalapi` behind RHCL / `quarkus-oidc`, configure non-localhost `RHCL_BRIDGE_URL` + `RHCL_BRIDGE_TOKEN` via ESO, and add OpenShift `Deployment`/`Service`/`NetworkPolicy` manifests.
- [ ] **Phase 1C — Interactive OpenAPI Docs & Bilingual EN/FR**: Enable Drupal multilingual modules (`language`, `locale`, `content_translation`, `config_translation`) and integrate `drupal/swagger_ui_formatter` on API detail pages.
- [ ] **Phase 3 — Approval Workflows & Notifications**: Add API Owner approval endpoints (`/api/v1/approvals`) + Drupal approval queue UI and `drupal/message_gcnotify` notifications for manual-approval tiers.
