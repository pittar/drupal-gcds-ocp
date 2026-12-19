<?php

declare(strict_types=1);

namespace Drupal\rhcl_portal\Catalog;

/**
 * Contract for fetching RHCL API catalog and developer application metadata.
 *
 * Currently implemented by MockApiCatalogProvider for UI prototyping.
 * In Phase 2, swap this service in rhcl_portal.services.yml to a Bridge client
 * that queries the Portal Provisioning Bridge microservice for live
 * RHCL 1.5 APIProduct CRDs and RHBK 26 application metadata.
 */
interface ApiCatalogProviderInterface {

  /**
   * Returns metadata describing the current developer identity.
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
   * @return array<int, array<string, mixed>>
   *   List of application metadata arrays (never containing plaintext secrets).
   */
  public function getApplications(): array;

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
