<?php

declare(strict_types=1);

namespace Drupal\rhcl_portal\Catalog;

/**
 * Mock implementation of ApiCatalogProviderInterface for UI preview.
 *
 * Mirrors the RHCL 1.5 APIProduct / AuthPolicy / RateLimitPolicy and RHBK 26
 * data model documented in portal.md.
 */
class MockApiCatalogProvider implements ApiCatalogProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function isLive(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getBridgeUrl(): string {
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function getLastError(): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getDeveloperIdentity(): array {
    return [
      'name' => 'Alex Tremblay',
      'initials' => 'AT',
      'email' => 'alex.tremblay@partner.example.gc.ca',
      'organization' => 'Ontario Health Digital',
      'org_id' => 'org-ontario-health',
      'realm' => 'external-api-portal',
      'roles' => ['api_developer', 'org_member'],
      'idp' => 'Red Hat Build of Keycloak 26 (Mock SSO)',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getApis(): array {
    return [
      [
        'slug' => 'registry-api',
        'name' => 'Business & Citizen Registry API',
        'version' => 'v2.4.0',
        'lifecycle' => 'GA',
        'protocol' => 'REST',
        'category' => 'Citizen Registry',
        'department' => 'Digital Services Registry',
        'summary' => 'Query verified business identifiers, registration status, and public entity records with real-time validation.',
        'description' => 'Authoritative read and controlled attestation API for registered organization profiles. Exposed via Kubernetes Gateway API HTTPRoute and enforced by RHCL 1.5 Authorino AuthPolicy using Red Hat Build of Keycloak 26 JWT claims.',
        'auth_type' => 'oauth2',
        'auth_label' => 'OAuth 2.0 / JWT',
        'auth_detail' => 'RHBK 26 client_credentials flow; Bearer JWT validated against realm JWKS by RHCL AuthPolicy.',
        'approval_mode' => 'Manual',
        'namespace' => 'api-registry',
        'crd_name' => 'registry-api-product',
        'gateway_url' => 'https://api.example.gc.ca/registry/v2',
        'token_url' => 'https://sso.example.gc.ca/realms/external-api-portal/protocol/openid-connect/token',
        'issuer_url' => 'https://sso.example.gc.ca/realms/external-api-portal',
        'scopes' => ['api:registry:read', 'api:registry:write'],
        'sla' => '99.95% uptime',
        'contact' => 'registry-api-team@example.gc.ca',
        'updated' => '2026-12-10',
        'tags' => ['identity', 'business', 'verification', 'production'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '60 req / min',
            'approval' => 'Automatic',
            'approval_label' => 'Automatic (Sandbox)',
            'notes' => 'Synthetic test fixtures; instant provisioning for evaluation.',
          ],
          [
            'name' => 'Silver',
            'code' => 'silver',
            'rate' => '250 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Standard production tier for verified partner organizations.',
          ],
          [
            'name' => 'Gold',
            'code' => 'gold',
            'rate' => '1,000 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'High-throughput production tier with dedicated SLA.',
          ],
        ],
        'endpoints' => [
          ['method' => 'GET', 'path' => '/entities/{id}', 'summary' => 'Fetch a verified registry entity by identifier.', 'scope' => 'api:registry:read'],
          ['method' => 'GET', 'path' => '/entities/search', 'summary' => 'Search active registrations by legal name or jurisdiction.', 'scope' => 'api:registry:read'],
          ['method' => 'POST', 'path' => '/entities/{id}/verifications', 'summary' => 'Submit a partner verification attestation.', 'scope' => 'api:registry:write'],
        ],
      ],
      [
        'slug' => 'weather-alerts-api',
        'name' => 'Weather & Climate Alerts API',
        'version' => 'v1.8.2',
        'lifecycle' => 'GA',
        'protocol' => 'REST',
        'category' => 'Open Data & Weather',
        'department' => 'Meteorological & Climate Services',
        'summary' => 'Real-time regional weather warnings, station observations, and severe climate advisories for public applications.',
        'description' => 'Low-friction open data API backed by RHCL 1.5 native APIKey CRDs (devportal.kuadrant.io). Ideal for civic apps, emergency dashboards, and quickstart prototypes.',
        'auth_type' => 'apikey',
        'auth_label' => 'API Key',
        'auth_detail' => 'RHCL devportal.kuadrant.io APIKey header (Authorization: APIKEY <key>).',
        'approval_mode' => 'Automatic',
        'namespace' => 'open-data',
        'crd_name' => 'weather-alerts-product',
        'gateway_url' => 'https://api.example.gc.ca/weather/v1',
        'token_url' => '',
        'issuer_url' => '',
        'scopes' => ['open-data:weather'],
        'sla' => '99.9% uptime',
        'contact' => 'opendata-weather@example.gc.ca',
        'updated' => '2026-12-14',
        'tags' => ['open-data', 'alerts', 'geojson', 'quickstart'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '120 req / min',
            'approval' => 'Automatic',
            'approval_label' => 'Automatic',
            'notes' => 'Instant APIKey Secret reconciliation via RHCL controller.',
          ],
          [
            'name' => 'Silver',
            'code' => 'silver',
            'rate' => '500 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Elevated quota for municipal and emergency portals.',
          ],
        ],
        'endpoints' => [
          ['method' => 'GET', 'path' => '/alerts/active', 'summary' => 'List active severe weather advisories by region code.', 'scope' => 'open-data:weather'],
          ['method' => 'GET', 'path' => '/stations/{stationId}/latest', 'summary' => 'Retrieve latest sensor observations for a station.', 'scope' => 'open-data:weather'],
          ['method' => 'GET', 'path' => '/forecasts/regional', 'summary' => 'Get 7-day regional forecast summaries in JSON or GeoJSON.', 'scope' => 'open-data:weather'],
        ],
      ],
      [
        'slug' => 'benefits-eligibility-api',
        'name' => 'Benefits Eligibility API',
        'version' => 'v3.1.0',
        'lifecycle' => 'GA',
        'protocol' => 'REST',
        'category' => 'Benefits & Services',
        'department' => 'Service Delivery Platform',
        'summary' => 'Evaluate program eligibility rules and retrieve bilingual benefit descriptions for partner service portals.',
        'description' => 'Stateless eligibility engine with organization-scoped rate limits keyed by the Keycloak org_id claim in RHCL Limitador RateLimitPolicy.',
        'auth_type' => 'oauth2',
        'auth_label' => 'OAuth 2.0 / JWT',
        'auth_detail' => 'RHBK 26 OAuth 2.0 client_credentials with api_plan and org_id JWT claims.',
        'approval_mode' => 'Manual',
        'namespace' => 'api-benefits',
        'crd_name' => 'benefits-eligibility-product',
        'gateway_url' => 'https://api.example.gc.ca/benefits/v3',
        'token_url' => 'https://sso.example.gc.ca/realms/external-api-portal/protocol/openid-connect/token',
        'issuer_url' => 'https://sso.example.gc.ca/realms/external-api-portal',
        'scopes' => ['api:benefits:read'],
        'sla' => '99.95% uptime',
        'contact' => 'benefits-platform@example.gc.ca',
        'updated' => '2026-12-02',
        'tags' => ['benefits', 'eligibility', 'bilingual', 'partner'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '60 req / min',
            'approval' => 'Automatic',
            'approval_label' => 'Automatic (Sandbox)',
            'notes' => 'Synthetic test personas only; instant credentials.',
          ],
          [
            'name' => 'Silver',
            'code' => 'silver',
            'rate' => '250 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Approved provincial, territorial, and municipal partners.',
          ],
          [
            'name' => 'Gold',
            'code' => 'gold',
            'rate' => '1,000 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'National integration throughput with priority support.',
          ],
        ],
        'endpoints' => [
          ['method' => 'POST', 'path' => '/eligibility/evaluate', 'summary' => 'Evaluate non-PII eligibility criteria against active programs.', 'scope' => 'api:benefits:read'],
          ['method' => 'GET', 'path' => '/programs', 'summary' => 'List published benefit programs with EN/FR summaries.', 'scope' => 'api:benefits:read'],
        ],
      ],
      [
        'slug' => 'transit-telemetry-api',
        'name' => 'Public Transit Telemetry API',
        'version' => 'v0.9.4',
        'lifecycle' => 'Beta',
        'protocol' => 'REST',
        'category' => 'Open Data & Weather',
        'department' => 'Transport Innovation Hub',
        'summary' => 'Access GTFS-RT vehicle positions, route disruptions, and live arrival estimates across participating regions.',
        'description' => 'Beta open data feed aggregated behind the RHCL Envoy gateway with per-key rate limiting and CORS enabled for browser prototypes.',
        'auth_type' => 'apikey',
        'auth_label' => 'API Key',
        'auth_detail' => 'RHCL devportal.kuadrant.io APIKey header (Authorization: APIKEY <key>).',
        'approval_mode' => 'Automatic',
        'namespace' => 'open-data',
        'crd_name' => 'transit-telemetry-product',
        'gateway_url' => 'https://api.example.gc.ca/transit/v0',
        'token_url' => '',
        'issuer_url' => '',
        'scopes' => ['open-data:transit'],
        'sla' => '99.5% (Beta target)',
        'contact' => 'transit-data@example.gc.ca',
        'updated' => '2026-11-28',
        'tags' => ['gtfs', 'mobility', 'realtime', 'beta'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '60 req / min',
            'approval' => 'Automatic',
            'approval_label' => 'Automatic',
            'notes' => 'Instant sandbox & prototyping access.',
          ],
          [
            'name' => 'Silver',
            'code' => 'silver',
            'rate' => '300 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Public rider apps with attribution.',
          ],
        ],
        'endpoints' => [
          ['method' => 'GET', 'path' => '/feeds/vehicles', 'summary' => 'Return live vehicle position snapshot.', 'scope' => 'open-data:transit'],
          ['method' => 'GET', 'path' => '/feeds/service-alerts', 'summary' => 'Fetch active detours and disruption notices.', 'scope' => 'open-data:transit'],
        ],
      ],
      [
        'slug' => 'notification-gateway-api',
        'name' => 'Notification Delivery Gateway API',
        'version' => 'v1.3.0',
        'lifecycle' => 'Beta',
        'protocol' => 'REST',
        'category' => 'Benefits & Services',
        'department' => 'Shared Messaging Services',
        'summary' => 'Trigger bilingual transactional email and SMS status notifications through a centrally audited delivery gateway.',
        'description' => 'Wraps template-based messaging behind RHCL rate limiting and scoped RHBK 26 service accounts so partner workflows can dispatch audited notifications safely.',
        'auth_type' => 'oauth2',
        'auth_label' => 'OAuth 2.0 / JWT',
        'auth_detail' => 'RHBK 26 client_credentials with strict template-level authorization claims.',
        'approval_mode' => 'Manual',
        'namespace' => 'api-notify',
        'crd_name' => 'notification-gateway-product',
        'gateway_url' => 'https://api.example.gc.ca/notify/v1',
        'token_url' => 'https://sso.example.gc.ca/realms/external-api-portal/protocol/openid-connect/token',
        'issuer_url' => 'https://sso.example.gc.ca/realms/external-api-portal',
        'scopes' => ['api:notify:send', 'api:notify:status'],
        'sla' => '99.9% uptime',
        'contact' => 'messaging-platform@example.gc.ca',
        'updated' => '2026-12-06',
        'tags' => ['email', 'sms', 'gc-notify', 'bilingual'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '30 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Allow-listed test recipients only.',
          ],
          [
            'name' => 'Silver',
            'code' => 'silver',
            'rate' => '200 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Operational transactional messaging.',
          ],
        ],
        'endpoints' => [
          ['method' => 'POST', 'path' => '/messages/email', 'summary' => 'Queue a bilingual template email notification.', 'scope' => 'api:notify:send'],
          ['method' => 'GET', 'path' => '/messages/{id}', 'summary' => 'Inspect delivery state and timestamp.', 'scope' => 'api:notify:status'],
        ],
      ],
      [
        'slug' => 'address-verification-grpc',
        'name' => 'Parcel & Address Verification API',
        'version' => 'v0.5.0',
        'lifecycle' => 'Alpha',
        'protocol' => 'gRPC',
        'category' => 'Geospatial & Standards',
        'department' => 'Geospatial Infrastructure Team',
        'summary' => 'Low-latency gRPC service for normalizing civic addresses, geocoding parcels, and validating postal regions.',
        'description' => 'Exposed via Kubernetes Gateway API GRPCRoute and protected by the same RHCL 1.5 AuthPolicy and Limitador tiers as REST APIs.',
        'auth_type' => 'oauth2',
        'auth_label' => 'OAuth 2.0 / JWT',
        'auth_detail' => 'RHBK 26 Bearer JWT passed via gRPC authorization metadata.',
        'approval_mode' => 'Automatic',
        'namespace' => 'api-geo',
        'crd_name' => 'address-verification-grpc-product',
        'gateway_url' => 'grpcs://api.example.gc.ca:443/geo.AddressService',
        'token_url' => 'https://sso.example.gc.ca/realms/external-api-portal/protocol/openid-connect/token',
        'issuer_url' => 'https://sso.example.gc.ca/realms/external-api-portal',
        'scopes' => ['api:address:verify'],
        'sla' => 'Best-effort (Alpha)',
        'contact' => 'geo-platform@example.gc.ca',
        'updated' => '2026-12-16',
        'tags' => ['grpc', 'geocoding', 'addresses', 'alpha'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '60 req / min',
            'approval' => 'Automatic',
            'approval_label' => 'Automatic (Sandbox)',
            'notes' => 'Early-access evaluation tier.',
          ],
        ],
        'endpoints' => [
          ['method' => 'RPC', 'path' => 'geo.AddressService/Normalize', 'summary' => 'Normalize and validate a structured street address.', 'scope' => 'api:address:verify'],
          ['method' => 'RPC', 'path' => 'geo.AddressService/Geocode', 'summary' => 'Resolve latitude/longitude and census tract code.', 'scope' => 'api:address:verify'],
        ],
      ],
      [
        'slug' => 'knowledge-search-mcp',
        'name' => 'Public Guidance Search (MCP)',
        'version' => 'v1.0.0',
        'lifecycle' => 'Beta',
        'protocol' => 'MCP',
        'category' => 'AI / MCP Gateway',
        'department' => 'Enterprise AI & Search',
        'summary' => 'Tool-level Model Context Protocol (MCP) server exposing curated public policy docs and service FAQs to approved AI agents.',
        'description' => 'Powered by RHCL 1.5 MCP Gateway 1.0 (GA) with RHBK 26 OAuth 2.0 protected-resource discovery (/.well-known/oauth-protected-resource) and fine-grained tool RBAC.',
        'auth_type' => 'oauth2',
        'auth_label' => 'OAuth 2.0 / JWT',
        'auth_detail' => 'RHBK 26 JWT with resource_access tool-level permissions via MCP Gateway 1.0.',
        'approval_mode' => 'Manual',
        'namespace' => 'api-mcp',
        'crd_name' => 'knowledge-search-mcp-product',
        'gateway_url' => 'https://api.example.gc.ca/mcp/knowledge',
        'token_url' => 'https://sso.example.gc.ca/realms/external-api-portal/protocol/openid-connect/token',
        'issuer_url' => 'https://sso.example.gc.ca/realms/external-api-portal',
        'scopes' => ['mcp:search:read'],
        'sla' => '99.5% (Beta target)',
        'contact' => 'mcp-gateway@example.gc.ca',
        'updated' => '2026-12-18',
        'tags' => ['mcp', 'ai', 'search', 'rhcl-1.5'],
        'tiers' => [
          [
            'name' => 'Bronze',
            'code' => 'bronze',
            'rate' => '30 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Sandboxed tool invocation quota for pilot agents.',
          ],
          [
            'name' => 'Silver',
            'code' => 'silver',
            'rate' => '150 req / min',
            'approval' => 'Manual',
            'approval_label' => 'Manual Review',
            'notes' => 'Approved agency assistant integrations.',
          ],
        ],
        'endpoints' => [
          ['method' => 'TOOL', 'path' => 'search_public_docs', 'summary' => 'Semantic search over published bilingual guidance documents.', 'scope' => 'mcp:search:read'],
          ['method' => 'TOOL', 'path' => 'get_service_summary', 'summary' => 'Retrieve structured metadata for a specific public service.', 'scope' => 'mcp:search:read'],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getApiBySlug(string $slug): ?array {
    foreach ($this->getApis() as $api) {
      if ($api['slug'] === $slug) {
        return $api;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getApplications(array $developerIdentity = []): array {
    return [
      [
        'id' => 'app-partner-benefits',
        'name' => 'Partner Benefits Connector',
        'description' => 'Server-to-server integration verifying partner organization records and evaluating benefit eligibility.',
        'environment' => 'Production',
        'auth_type' => 'oauth2',
        'auth_label' => 'OAuth 2.0 / JWT',
        'client_id' => 'org-ontario-health-benefits-prod',
        'status' => 'Active',
        'created' => '2026-10-14',
        'subscriptions' => [
          [
            'api_slug' => 'benefits-eligibility-api',
            'tier' => 'Silver',
            'rate' => '250 req / min',
            'status' => 'Approved',
          ],
          [
            'api_slug' => 'registry-api',
            'tier' => 'Silver',
            'rate' => '250 req / min',
            'status' => 'Pending Approval',
          ],
        ],
      ],
      [
        'id' => 'app-weather-sandbox',
        'name' => 'Sandbox Climate Dashboard',
        'description' => 'Public-facing prototype displaying active regional weather warnings and live transit disruption alerts.',
        'environment' => 'Sandbox',
        'auth_type' => 'apikey',
        'auth_label' => 'API Key',
        'client_id' => 'ak_sandbox_weather_••••_9f2a',
        'status' => 'Active',
        'created' => '2026-12-01',
        'subscriptions' => [
          [
            'api_slug' => 'weather-alerts-api',
            'tier' => 'Bronze',
            'rate' => '120 req / min',
            'status' => 'Approved',
          ],
          [
            'api_slug' => 'transit-telemetry-api',
            'tier' => 'Bronze',
            'rate' => '60 req / min',
            'status' => 'Approved',
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCatalogMeta(array $apis): array {
    $categories = [];
    $auth_types = [];
    $protocols = [];
    $ga_count = 0;
    $oauth_count = 0;
    $auto_count = 0;

    foreach ($apis as $api) {
      $categories[$api['category']] = $api['category'];
      $auth_types[$api['auth_type']] = $api['auth_label'];
      $protocols[$api['protocol']] = $api['protocol'];
      if ($api['lifecycle'] === 'GA') {
        $ga_count++;
      }
      if ($api['auth_type'] === 'oauth2') {
        $oauth_count++;
      }
      if ($api['approval_mode'] === 'Automatic') {
        $auto_count++;
      }
    }

    ksort($categories);
    ksort($protocols);

    return [
      'categories' => array_values($categories),
      'auth_types' => $auth_types,
      'lifecycles' => ['GA', 'Beta', 'Alpha'],
      'protocols' => array_values($protocols),
      'stats' => [
        'total' => count($apis),
        'ga' => $ga_count,
        'oauth' => $oauth_count,
        'auto' => $auto_count,
        'llm' => 0,
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function createSubscription(array $developerIdentity, array $payload): array {
    throw new \RuntimeException('MockApiCatalogProvider does not support server-side subscription creation.');
  }

  /**
   * {@inheritdoc}
   */
  public function rotateSubscriptionSecret(array $developerIdentity, string $appId, string $subscriptionId): array {
    throw new \RuntimeException('MockApiCatalogProvider does not support server-side secret rotation.');
  }

  /**
   * {@inheritdoc}
   */
  public function revokeSubscription(array $developerIdentity, string $appId, string $subscriptionId): void {
    throw new \RuntimeException('MockApiCatalogProvider does not support server-side revocation.');
  }

  /**
   * {@inheritdoc}
   */
  public function deleteApplication(array $developerIdentity, string $appId): void {
    throw new \RuntimeException('MockApiCatalogProvider does not support server-side application deletion.');
  }

}
