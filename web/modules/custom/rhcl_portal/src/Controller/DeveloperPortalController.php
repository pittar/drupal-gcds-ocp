<?php

declare(strict_types=1);

namespace Drupal\rhcl_portal\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\rhcl_portal\Catalog\ApiCatalogProviderInterface;
use Drupal\rhcl_portal\Catalog\BridgeApiException;
use Drupal\user\UserDataInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Renders the RHCL Developer Portal UI pages, Keycloak OIDC login flow, and
 * authenticated backend proxy endpoints to the Portal Provisioning Bridge.
 *
 * The API catalog and API documentation pages are public. Authentication via
 * Drupal + Keycloak (OpenID Connect) is required only when requesting API
 * credentials or managing applications under My Applications.
 */
class DeveloperPortalController extends ControllerBase {

  private const CSRF_TOKEN_VALUE = 'rhcl_portal_api';

  /**
   * Optional OpenID Connect client manager service.
   *
   * @var object|null
   */
  protected $oidcClientManager;

  /**
   * Optional OpenID Connect claims service.
   *
   * @var object|null
   */
  protected $oidcClaims;

  public function __construct(
    protected ApiCatalogProviderInterface $catalogProvider,
    protected RequestStack $requestStack,
    protected UserDataInterface $userData,
    protected CsrfTokenGenerator $csrfToken,
    $oidcClientManager = NULL,
    $oidcClaims = NULL,
  ) {
    $this->oidcClientManager = $oidcClientManager;
    $this->oidcClaims = $oidcClaims;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rhcl_portal.catalog_provider'),
      $container->get('request_stack'),
      $container->get('user.data'),
      $container->get('csrf_token'),
      $container->has('plugin.manager.openid_connect_client')
        ? $container->get('plugin.manager.openid_connect_client')
        : NULL,
      $container->has('openid_connect.claims')
        ? $container->get('openid_connect.claims')
        : NULL,
    );
  }

  /**
   * Returns whether Keycloak (generic OpenID Connect client) is configured.
   */
  protected function isOidcConfigured(): bool {
    if ($this->oidcClientManager === NULL) {
      return FALSE;
    }
    $config = $this->config('openid_connect.settings.generic');
    if (!$config->get('enabled')) {
      return FALSE;
    }
    $settings = (array) $config->get('settings');
    $client_id = trim((string) ($settings['client_id'] ?? ''));
    $auth_ep = trim((string) ($settings['authorization_endpoint'] ?? ''));
    $token_ep = trim((string) ($settings['token_endpoint'] ?? ''));
    $userinfo_ep = trim((string) ($settings['userinfo_endpoint'] ?? ''));

    if ($client_id === '' || $auth_ep === '' || $token_ep === '' || $userinfo_ep === '') {
      return FALSE;
    }
    if (str_contains($auth_ep, 'example.com/oauth2/authorize')) {
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Returns the absolute OIDC callback URL to register in Keycloak.
   */
  protected function getOidcRedirectUri(): string {
    try {
      return Url::fromRoute('openid_connect.redirect_controller_redirect', [
        'client_name' => 'generic',
      ], ['absolute' => TRUE])->toString();
    }
    catch (\Exception $e) {
      $request = $this->requestStack->getCurrentRequest();
      $origin = $request ? $request->getSchemeAndHttpHost() : 'http://localhost:8080';
      return $origin . '/openid-connect/generic';
    }
  }

  /**
   * Extracts a readable Keycloak realm label from the configured auth endpoint.
   */
  protected function getConfiguredRealmLabel(): string {
    $auth_ep = (string) $this->config('openid_connect.settings.generic')->get('settings.authorization_endpoint');
    if (preg_match('#/realms/([^/]+)/#', $auth_ep, $matches)) {
      return rawurldecode($matches[1]);
    }
    return '';
  }

  /**
   * Builds developer identity metadata for the current authenticated user.
   */
  protected function getCurrentDeveloperIdentity(): array {
    $account = $this->currentUser();
    if (!$account->isAuthenticated()) {
      return [];
    }

    $uid = (int) $account->id();
    $oidc_profile = $this->userData->get('rhcl_portal', $uid, 'oidc_profile');
    $oidc_profile = is_array($oidc_profile) ? $oidc_profile : [];

    $sub = trim((string) ($oidc_profile['sub'] ?? ''));
    if ($sub === '') {
      $sub = 'drupal-uid-' . $uid;
    }

    $display_name = trim((string) ($oidc_profile['name'] ?? '')) ?: (string) $account->getDisplayName();
    $email = trim((string) ($oidc_profile['email'] ?? '')) ?: (string) $account->getEmail();
    $org_name = trim((string) ($oidc_profile['organization'] ?? ''));
    $org_id = trim((string) ($oidc_profile['org_id'] ?? ''));

    if ($org_name === '') {
      $org_name = (string) $this->t('Developer Account');
    }
    if ($org_id === '') {
      $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $account->getAccountName()) ?: 'user-' . $uid);
      $org_id = 'dev-' . trim($slug, '-');
    }

    // Build 1-2 character initials from display name.
    $parts = preg_split('/[\s._-]+/', trim($display_name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
      if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
      }
    }
    if ($initials === '') {
      $initials = 'DV';
    }

    return [
      'uid' => $uid,
      'sub' => $sub,
      'name' => $display_name,
      'initials' => $initials,
      'email' => $email,
      'organization' => $org_name,
      'org_id' => $org_id,
      'realm' => $this->getConfiguredRealmLabel(),
      'roles' => $account->getRoles(TRUE),
      'idp' => !empty($oidc_profile['sub'])
        ? (string) $this->t('Keycloak SSO (OpenID Connect)')
        : (string) $this->t('Drupal Account'),
    ];
  }

  /**
   * Builds shared drupalSettings for client-side live bridge calls.
   */
  protected function buildPortalJsSettings(): array {
    $isAuth = $this->currentUser()->isAuthenticated();
    return [
      'rhclPortal' => [
        'live' => $this->catalogProvider->isLive(),
        'csrfToken' => $isAuth ? $this->csrfToken->get(self::CSRF_TOKEN_VALUE) : '',
        'endpoints' => [
          'subscribe' => Url::fromRoute('rhcl_portal.api.subscribe')->toString(),
          'appsBase' => '/developer-portal/api/applications',
        ],
      ],
    ];
  }

  /**
   * Validates an internal portal return path (without fragment) to prevent open redirects.
   */
  protected function sanitizeReturnPath(?string $path, string $fallback = '/developer-portal'): string {
    if ($path !== NULL) {
      $path_only = explode('#', $path, 2)[0];
      if (preg_match('#^/developer-portal(?:/[a-z0-9/._-]*)?$#i', $path_only)) {
        return $path_only;
      }
    }
    return $fallback;
  }

  /**
   * Builds the Keycloak Sign-In Gate render array.
   */
  protected function buildSignInGate(string $returnTo = '/developer-portal', string $reason = ''): array {
    return [
      '#theme' => 'rhcl_portal_sign_in',
      '#active_route' => 'sign_in',
      '#current_path' => '/developer-portal/sign-in',
      '#return_to' => $this->sanitizeReturnPath($returnTo),
      '#gate_reason' => $reason,
      '#developer_user' => $this->getCurrentDeveloperIdentity(),
      '#is_authenticated' => $this->currentUser()->isAuthenticated(),
      '#oidc_configured' => $this->isOidcConfigured(),
      '#oidc_redirect_uri' => $this->getOidcRedirectUri(),
      '#oidc_realm_label' => $this->getConfiguredRealmLabel(),
      '#bridge_live' => $this->catalogProvider->isLive(),
      '#bridge_url' => $this->catalogProvider->getBridgeUrl(),
      '#bridge_error' => $this->catalogProvider->getLastError(),
      '#attached' => [
        'library' => ['rhcl_portal/portal'],
      ],
      '#cache' => [
        'max-age' => 0,
        'contexts' => ['user.roles:authenticated', 'url.query_args:return'],
        'tags' => ['config:openid_connect.settings.generic'],
      ],
    ];
  }

  /**
   * Renders the public API Discovery catalog page.
   */
  public function catalog(): array {
    $apis = $this->catalogProvider->getApis();
    $meta = $this->catalogProvider->getCatalogMeta($apis);

    return [
      '#theme' => 'rhcl_portal_catalog',
      '#apis' => $apis,
      '#categories' => $meta['categories'],
      '#auth_types' => $meta['auth_types'],
      '#lifecycles' => $meta['lifecycles'],
      '#protocols' => $meta['protocols'],
      '#stats' => $meta['stats'],
      '#active_route' => 'catalog',
      '#current_path' => '/developer-portal',
      '#developer_user' => $this->getCurrentDeveloperIdentity(),
      '#is_authenticated' => $this->currentUser()->isAuthenticated(),
      '#oidc_configured' => $this->isOidcConfigured(),
      '#bridge_live' => $this->catalogProvider->isLive(),
      '#bridge_url' => $this->catalogProvider->getBridgeUrl(),
      '#bridge_error' => $this->catalogProvider->getLastError(),
      '#attached' => [
        'library' => ['rhcl_portal/portal'],
        'drupalSettings' => $this->buildPortalJsSettings(),
      ],
      '#cache' => [
        'max-age' => 0,
        'contexts' => ['user'],
        'tags' => ['config:openid_connect.settings.generic'],
      ],
    ];
  }

  /**
   * Renders the public API Detail page (login required to request access).
   */
  public function apiDetail(string $slug): array {
    $api = $this->catalogProvider->getApiBySlug($slug);
    if (!$api) {
      throw new NotFoundHttpException();
    }

    $identity = $this->getCurrentDeveloperIdentity();
    $apps = !empty($identity) ? $this->catalogProvider->getApplications($identity) : [];

    return [
      '#theme' => 'rhcl_portal_api_detail',
      '#api' => $api,
      '#apps' => $apps,
      '#active_route' => 'catalog',
      '#current_path' => '/developer-portal/apis/' . $slug,
      '#developer_user' => $identity,
      '#is_authenticated' => $this->currentUser()->isAuthenticated(),
      '#oidc_configured' => $this->isOidcConfigured(),
      '#bridge_live' => $this->catalogProvider->isLive(),
      '#bridge_url' => $this->catalogProvider->getBridgeUrl(),
      '#bridge_error' => $this->catalogProvider->getLastError(),
      '#attached' => [
        'library' => ['rhcl_portal/portal'],
        'drupalSettings' => $this->buildPortalJsSettings(),
      ],
      '#cache' => [
        'max-age' => 0,
        'contexts' => ['user'],
        'tags' => ['config:openid_connect.settings.generic'],
      ],
    ];
  }

  /**
   * Dynamic page title for the API detail page.
   */
  public function apiDetailTitle(string $slug): string {
    $api = $this->catalogProvider->getApiBySlug($slug);
    return $api ? $api['name'] : (string) $this->t('API not found');
  }

  /**
   * Renders the My Applications page (requires Drupal / Keycloak login).
   */
  public function myApps(): array {
    if (!$this->currentUser()->isAuthenticated()) {
      return $this->buildSignInGate(
        '/developer-portal/my-apps',
        (string) $this->t('Sign in with Keycloak to register applications, view subscriptions, and rotate API credentials.'),
      );
    }

    $identity = $this->getCurrentDeveloperIdentity();
    $apis = $this->catalogProvider->getApis();
    $apis_by_slug = [];
    foreach ($apis as $api) {
      $apis_by_slug[$api['slug']] = $api;
    }
    $apps = $this->catalogProvider->getApplications($identity);

    return [
      '#theme' => 'rhcl_portal_my_apps',
      '#apps' => $apps,
      '#apis' => $apis,
      '#apis_by_slug' => $apis_by_slug,
      '#active_route' => 'my_apps',
      '#current_path' => '/developer-portal/my-apps',
      '#developer_user' => $identity,
      '#is_authenticated' => TRUE,
      '#oidc_configured' => $this->isOidcConfigured(),
      '#bridge_live' => $this->catalogProvider->isLive(),
      '#bridge_url' => $this->catalogProvider->getBridgeUrl(),
      '#bridge_error' => $this->catalogProvider->getLastError(),
      '#attached' => [
        'library' => ['rhcl_portal/portal'],
        'drupalSettings' => $this->buildPortalJsSettings(),
      ],
      '#cache' => [
        'max-age' => 0,
        'contexts' => ['user'],
        'tags' => ['config:openid_connect.settings.generic'],
      ],
    ];
  }

  /**
   * Renders the Keycloak Sign-In Gate page.
   */
  public function signIn(): array {
    $request = $this->requestStack->getCurrentRequest();
    $returnTo = $request ? $request->query->get('return') : NULL;
    return $this->buildSignInGate(
      $this->sanitizeReturnPath($returnTo),
      (string) $this->t('Browsing APIs and documentation is public. Sign in with Keycloak when you are ready to request API credentials or manage applications.'),
    );
  }

  /**
   * Initiates the real OpenID Connect redirect to Keycloak.
   */
  public function login(): Response {
    $request = $this->requestStack->getCurrentRequest();
    $returnTo = $this->sanitizeReturnPath($request ? $request->query->get('return') : NULL);

    if ($this->currentUser()->isAuthenticated()) {
      return new RedirectResponse($returnTo);
    }

    if (!$this->isOidcConfigured()) {
      $this->messenger()->addWarning($this->t('Keycloak OpenID Connect is not configured yet. Set KEYCLOAK_BASE_URL, KEYCLOAK_REALM, KEYCLOAK_CLIENT_ID, and KEYCLOAK_CLIENT_SECRET (or configure OpenID Connect in Drupal admin).'));
      return new RedirectResponse(Url::fromRoute('rhcl_portal.sign_in', [], [
        'query' => ['return' => $returnTo],
      ])->toString());
    }

    if ($request && $request->hasSession()) {
      $request->getSession()->start();
    }
    $_SESSION['openid_connect_destination'] = [
      $returnTo,
      ['query' => ''],
    ];
    $_SESSION['openid_connect_op'] = 'login';

    $configuration = (array) $this->config('openid_connect.settings.generic')->get('settings');
    /** @var \Drupal\openid_connect\Plugin\OpenIDConnectClientInterface $client */
    $client = $this->oidcClientManager->createInstance('generic', $configuration);

    $scopes = 'openid email profile';
    if ($this->oidcClaims !== NULL) {
      $configured_scopes = (string) $this->oidcClaims->getScopes($client);
      $scope_list = array_unique(array_filter(array_merge(
        ['openid', 'email', 'profile'],
        preg_split('/\s+/', trim($configured_scopes)) ?: [],
      )));
      $scopes = implode(' ', $scope_list);
    }

    return $client->authorize($scopes);
  }

  /**
   * Authenticated proxy endpoint: request an API subscription via portalapi.
   */
  public function apiSubscribe(Request $request): JsonResponse {
    if ($error = $this->validateCsrf($request)) {
      return $error;
    }

    $payload = json_decode((string) $request->getContent(), TRUE);
    if (!is_array($payload)) {
      return $this->noStoreJson(['code' => 'BAD_REQUEST', 'message' => 'Invalid JSON request body.'], 400);
    }

    $identity = $this->getCurrentDeveloperIdentity();
    try {
      $result = $this->catalogProvider->createSubscription($identity, $payload);
      return $this->noStoreJson($result, 201);
    }
    catch (BridgeApiException $e) {
      return $this->noStoreJson([
        'code' => $e->getErrorCode(),
        'message' => $e->getMessage(),
      ], $e->getStatusCode());
    }
    catch (\Throwable $e) {
      return $this->noStoreJson([
        'code' => 'INTERNAL_ERROR',
        'message' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Authenticated proxy endpoint: rotate a subscription secret via portalapi.
   */
  public function apiRotateSecret(Request $request, string $app_id, string $subscription_id): JsonResponse {
    if ($error = $this->validateCsrf($request)) {
      return $error;
    }

    $identity = $this->getCurrentDeveloperIdentity();
    try {
      $result = $this->catalogProvider->rotateSubscriptionSecret($identity, $app_id, $subscription_id);
      return $this->noStoreJson($result, 200);
    }
    catch (BridgeApiException $e) {
      return $this->noStoreJson([
        'code' => $e->getErrorCode(),
        'message' => $e->getMessage(),
      ], $e->getStatusCode());
    }
    catch (\Throwable $e) {
      return $this->noStoreJson([
        'code' => 'INTERNAL_ERROR',
        'message' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Authenticated proxy endpoint: revoke a subscription via portalapi.
   */
  public function apiRevokeSubscription(Request $request, string $app_id, string $subscription_id): JsonResponse {
    if ($error = $this->validateCsrf($request)) {
      return $error;
    }

    $identity = $this->getCurrentDeveloperIdentity();
    try {
      $this->catalogProvider->revokeSubscription($identity, $app_id, $subscription_id);
      return $this->noStoreJson(['revoked' => TRUE], 200);
    }
    catch (BridgeApiException $e) {
      return $this->noStoreJson([
        'code' => $e->getErrorCode(),
        'message' => $e->getMessage(),
      ], $e->getStatusCode());
    }
    catch (\Throwable $e) {
      return $this->noStoreJson([
        'code' => 'INTERNAL_ERROR',
        'message' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Authenticated proxy endpoint: delete an application via portalapi.
   */
  public function apiDeleteApplication(Request $request, string $app_id): JsonResponse {
    if ($error = $this->validateCsrf($request)) {
      return $error;
    }

    $identity = $this->getCurrentDeveloperIdentity();
    try {
      $this->catalogProvider->deleteApplication($identity, $app_id);
      return $this->noStoreJson(['deleted' => TRUE], 200);
    }
    catch (BridgeApiException $e) {
      return $this->noStoreJson([
        'code' => $e->getErrorCode(),
        'message' => $e->getMessage(),
      ], $e->getStatusCode());
    }
    catch (\Throwable $e) {
      return $this->noStoreJson([
        'code' => 'INTERNAL_ERROR',
        'message' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Validates the X-CSRF-Token header on state-changing portal proxy requests.
   */
  protected function validateCsrf(Request $request): ?JsonResponse {
    $token = (string) $request->headers->get('X-CSRF-Token', '');
    if ($token === '' || !$this->csrfToken->validate($token, self::CSRF_TOKEN_VALUE)) {
      return $this->noStoreJson([
        'code' => 'INVALID_CSRF_TOKEN',
        'message' => 'Missing or invalid CSRF token. Please reload the page and try again.',
      ], 403);
    }
    return NULL;
  }

  /**
   * Returns a JSON response strictly marked Cache-Control: no-store (ADR-007).
   */
  protected function noStoreJson(array $data, int $status = 200): JsonResponse {
    $response = new JsonResponse($data, $status);
    $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    $response->headers->set('Pragma', 'no-cache');
    return $response;
  }

}
