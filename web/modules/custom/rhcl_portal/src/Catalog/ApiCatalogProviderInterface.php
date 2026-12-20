<?php

declare(strict_types=1);

namespace Drupal\rhcl_portal\Catalog;

/**
 * Contract for fetching RHCL API catalog and managing developer applications.
 *
 * Implemented by BridgeApiCatalogProvider (live portalapi Quarkus microservice)
 * and MockApiCatalogProvider (offline UI prototype fallback).
 */
interface ApiCatalogProviderInterface {

  /**
   * Returns TRUE when backed by the live Portal Provisioning Bridge service.
   */
  public function isLive(): bool;

  /**
   * Returns the configured Bridge base URL (empty for mock provider).
   */
  public function getBridgeUrl(): string;

  /**
   * Returns the last upstream bridge error message, if any.
   */
  public function getLastError(): ?string;

  /**
   * Returns metadata describing a fallback/mock developer identity.
   *
   * @return array<string, mixed>
   *   Developer display name, email, organization, realm, and roles.
   */
  public function getDeveloperIdentity(): array;

  /**
   * Returns all published API products visible in the catalog.
   *
   * @return array<int, array<string, mixed>>
   *   List of API product arrays.
   */
  public function getApis(): array;

  /**
   * Returns a single API product by URL slug.
   *
   * @param string $slug
   *   Machine-friendly API identifier.
   *
   * @return array<string, mixed>|null
   *   The API product array, or NULL if not found.
   */
  public function getApiBySlug(string $slug): ?array;

  /**
   * Returns registered applications for the active developer/organization.
   *
   * @param array<string, mixed> $developerIdentity
   *   Current authenticated developer identity (sub, email, org_id).
   *
   * @return array<int, array<string, mixed>>
   *   List of application metadata arrays (never containing plaintext secrets).
   */
  public function getApplications(array $developerIdentity = []): array;

  /**
   * Creates a new API subscription for the authenticated developer/org.
   *
   * @param array<string, mixed> $developerIdentity
   *   Current authenticated developer identity (sub, email, org_id).
   * @param array<string, mixed> $payload
   *   Subscription request payload (api_slug, tier, app_id, app_name, etc.).
   *
   * @return array<string, mixed>
   *   One-time provisioned credential response (never persisted in Drupal).
   */
  public function createSubscription(array $developerIdentity, array $payload): array;

  /**
   * Rotates the secret/API key for a subscription and returns the new value once.
   *
   * @param array<string, mixed> $developerIdentity
   *   Current authenticated developer identity.
   * @param string $appId
   *   Application identifier.
   * @param string $subscriptionId
   *   Subscription / APIKey identifier.
   *
   * @return array<string, mixed>
   *   One-time rotated credential response.
   */
  public function rotateSubscriptionSecret(array $developerIdentity, string $appId, string $subscriptionId): array;

  /**
   * Revokes a single API subscription.
   */
  public function revokeSubscription(array $developerIdentity, string $appId, string $subscriptionId): void;

  /**
   * Deletes an application and revokes all of its subscriptions.
   */
  public function deleteApplication(array $developerIdentity, string $appId): void;

  /**
   * Computes unique filter facets and summary metrics from an API list.
   *
   * @param array<int, array<string, mixed>> $apis
   *   List of API product arrays.
   *
   * @return array<string, mixed>
   *   Facet lists and aggregate stats.
   */
  public function getCatalogMeta(array $apis): array;

}
