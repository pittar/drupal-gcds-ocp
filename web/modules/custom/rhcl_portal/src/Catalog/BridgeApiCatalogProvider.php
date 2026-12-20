<?php

declare(strict_types=1);

namespace Drupal\rhcl_portal\Catalog;

use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Psr\Log\LoggerInterface;

/**
 * Live implementation of ApiCatalogProviderInterface backed by portalapi.
 *
 * Connects to the Quarkus Portal Provisioning Bridge configured via
 * $settings['rhcl_portal'] (populated from RHCL_BRIDGE_URL and optional
 * RHCL_BRIDGE_TOKEN environment variables in settings.php).
 */
class BridgeApiCatalogProvider implements ApiCatalogProviderInterface {

  protected ?string $lastError = NULL;

  public function __construct(
    protected ClientInterface $httpClient,
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isLive(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getBridgeUrl(): string {
    $cfg = (array) Settings::get('rhcl_portal', []);
    return rtrim((string) ($cfg['bridge_url'] ?? 'http://127.0.0.1:8081'), '/');
  }

  /**
   * {@inheritdoc}
   */
  public function getLastError(): ?string {
    return $this->lastError;
  }

  /**
   * {@inheritdoc}
   */
  public function getDeveloperIdentity(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getApis(): array {
    $this->lastError = NULL;
    try {
      $data = $this->requestJson('GET', '/api/v1/apis');
      $apis = $data['apis'] ?? [];
      return is_array($apis) ? array_map([$this, 'normalizeApi'], $apis) : [];
    }
    catch (\Throwable $e) {
      $this->lastError = $e->getMessage();
      $this->logger->warning('Failed to fetch API catalog from portalapi (@url): @message', [
        '@url' => $this->getBridgeUrl(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getApiBySlug(string $slug): ?array {
    $this->lastError = NULL;
    try {
      $data = $this->requestJson('GET', '/api/v1/apis/' . rawurlencode($slug));
      return is_array($data) && !empty($data['slug']) ? $this->normalizeApi($data) : NULL;
    }
    catch (BridgeApiException $e) {
      if ($e->getStatusCode() === 404) {
        return NULL;
      }
      $this->lastError = $e->getMessage();
      $this->logger->warning('Failed to fetch API @slug from portalapi: @message', [
        '@slug' => $slug,
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }
    catch (\Throwable $e) {
      $this->lastError = $e->getMessage();
      $this->logger->warning('Failed to fetch API @slug from portalapi: @message', [
        '@slug' => $slug,
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getApplications(array $developerIdentity = []): array {
    if (empty($developerIdentity['sub'])) {
      return [];
    }
    $this->lastError = NULL;
    try {
      $data = $this->requestJson('GET', '/api/v1/applications', [], $this->identityHeaders($developerIdentity));
      $apps = $data['applications'] ?? [];
      return is_array($apps) ? $apps : [];
    }
    catch (\Throwable $e) {
      $this->lastError = $e->getMessage();
      $this->logger->warning('Failed to fetch applications from portalapi: @message', [
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * {@inheritdoc}
   */
  public function createSubscription(array $developerIdentity, array $payload): array {
    $appId = trim((string) ($payload['app_id'] ?? ''));
    $path = $appId !== ''
      ? '/api/v1/applications/' . rawurlencode($appId) . '/subscriptions'
      : '/api/v1/subscriptions';

    return $this->requestJson('POST', $path, $payload, $this->identityHeaders($developerIdentity));
  }

  /**
   * {@inheritdoc}
   */
  public function rotateSubscriptionSecret(array $developerIdentity, string $appId, string $subscriptionId): array {
    $path = sprintf(
      '/api/v1/applications/%s/subscriptions/%s/rotate-secret',
      rawurlencode($appId),
      rawurlencode($subscriptionId),
    );
    return $this->requestJson('POST', $path, [], $this->identityHeaders($developerIdentity));
  }

  /**
   * {@inheritdoc}
   */
  public function revokeSubscription(array $developerIdentity, string $appId, string $subscriptionId): void {
    $path = sprintf(
      '/api/v1/applications/%s/subscriptions/%s',
      rawurlencode($appId),
      rawurlencode($subscriptionId),
    );
    $this->requestJson('DELETE', $path, [], $this->identityHeaders($developerIdentity));
  }

  /**
   * {@inheritdoc}
   */
  public function deleteApplication(array $developerIdentity, string $appId): void {
    $path = '/api/v1/applications/' . rawurlencode($appId);
    $this->requestJson('DELETE', $path, [], $this->identityHeaders($developerIdentity));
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
    $llm_count = 0;

    foreach ($apis as $api) {
      if (!empty($api['category'])) {
        $categories[$api['category']] = $api['category'];
      }
      if (!empty($api['auth_type'])) {
        $auth_types[$api['auth_type']] = $api['auth_label'] ?? $api['auth_type'];
      }
      if (!empty($api['protocol'])) {
        $protocols[$api['protocol']] = $api['protocol'];
      }
      if (($api['lifecycle'] ?? '') === 'GA') {
        $ga_count++;
      }
      if (($api['auth_type'] ?? '') === 'oauth2') {
        $oauth_count++;
      }
      if (($api['approval_mode'] ?? '') === 'Automatic') {
        $auto_count++;
      }
      if (($api['protocol'] ?? '') === 'LLM') {
        $llm_count++;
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
        'llm' => $llm_count,
      ],
    ];
  }

  /**
   * Normalizes API fields with safe defaults so Twig templates never error.
   *
   * @param array<string, mixed> $api
   *   Raw API array from portalapi.
   *
   * @return array<string, mixed>
   */
  protected function normalizeApi(array $api): array {
    return $api + [
      'slug' => '',
      'name' => '',
      'version' => 'v1',
      'lifecycle' => 'GA',
      'protocol' => 'REST',
      'category' => 'General APIs',
      'department' => '',
      'summary' => '',
      'description' => '',
      'auth_type' => 'none',
      'auth_label' => 'Public',
      'auth_detail' => '',
      'auth_header' => '',
      'approval_mode' => 'Manual',
      'namespace' => '',
      'crd_name' => '',
      'gateway_url' => '',
      'token_url' => '',
      'issuer_url' => '',
      'openapi_url' => '',
      'docs_url' => '',
      'git_repository' => '',
      'scopes' => [],
      'sla' => '',
      'contact' => '',
      'updated' => '',
      'tags' => [],
      'tiers' => [],
      'endpoints' => [],
      'model' => NULL,
    ];
  }

  /**
   * Builds trusted developer identity headers for portalapi tenancy checks.
   *
   * @param array<string, mixed> $developerIdentity
   *   Developer identity array.
   *
   * @return array<string, string>
   */
  protected function identityHeaders(array $developerIdentity): array {
    $headers = [];
    if (!empty($developerIdentity['sub'])) {
      $headers['X-Portal-User-Sub'] = (string) $developerIdentity['sub'];
    }
    if (!empty($developerIdentity['email'])) {
      $headers['X-Portal-User-Email'] = (string) $developerIdentity['email'];
    }
    if (!empty($developerIdentity['org_id'])) {
      $headers['X-Portal-Org-Id'] = (string) $developerIdentity['org_id'];
    }
    return $headers;
  }

  /**
   * Executes a JSON HTTP request against portalapi.
   *
   * @param string $method
   *   HTTP verb.
   * @param string $path
   *   Endpoint path beginning with '/'.
   * @param array<string, mixed> $jsonBody
   *   Optional JSON request body.
   * @param array<string, string> $extraHeaders
   *   Optional extra headers.
   *
   * @return array<string, mixed>
   *
   * @throws \Drupal\rhcl_portal\Catalog\BridgeApiException
   */
  protected function requestJson(string $method, string $path, array $jsonBody = [], array $extraHeaders = []): array {
    $cfg = (array) Settings::get('rhcl_portal', []);
    $baseUrl = $this->getBridgeUrl();
    $token = (string) ($cfg['bridge_token'] ?? '');
    $timeout = (float) ($cfg['bridge_timeout'] ?? 5.0);

    $headers = [
      'Accept' => 'application/json',
    ] + $extraHeaders;

    if ($token !== '') {
      $headers['Authorization'] = 'Bearer ' . $token;
    }

    $options = [
      'headers' => $headers,
      'timeout' => $timeout,
      'connect_timeout' => min($timeout, 3.0),
    ];
    if (!empty($jsonBody)) {
      $options['json'] = $jsonBody;
    }

    try {
      $response = $this->httpClient->request($method, $baseUrl . $path, $options);
      $statusCode = $response->getStatusCode();
      $body = (string) $response->getBody();
      if ($statusCode === 204 || trim($body) === '') {
        return [];
      }
      $decoded = json_decode($body, TRUE);
      return is_array($decoded) ? $decoded : [];
    }
    catch (RequestException $e) {
      $response = $e->getResponse();
      $statusCode = $response ? $response->getStatusCode() : 503;
      $message = $e->getMessage();
      $errorCode = 'BRIDGE_ERROR';
      if ($response) {
        $raw = (string) $response->getBody();
        $decoded = json_decode($raw, TRUE);
        if (is_array($decoded)) {
          $message = (string) ($decoded['message'] ?? $message);
          if (!empty($decoded['details'])) {
            $message .= ' (' . $decoded['details'] . ')';
          }
          $errorCode = (string) ($decoded['code'] ?? $errorCode);
        }
      }
      throw new BridgeApiException($message, $statusCode, $errorCode, $e);
    }
    catch (GuzzleException $e) {
      throw new BridgeApiException(
        'Unable to reach Portal Provisioning Bridge at ' . $baseUrl . ': ' . $e->getMessage(),
        503,
        'BRIDGE_UNAVAILABLE',
        $e,
      );
    }
  }

}
