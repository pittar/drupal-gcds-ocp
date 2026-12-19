<?php

/**
 * @file
 * Idempotent Drush script to create/update the public Home, About, and
 * Projects pages, path aliases, and Main menu links for this site.
 *
 * Usage: ./vendor/bin/drush php:script scripts/seed-site-pages.php
 */

declare(strict_types=1);

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;

$node_storage = \Drupal::entityTypeManager()->getStorage('node');
$alias_storage = \Drupal::entityTypeManager()->getStorage('path_alias');
$menu_storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');

$pages = [
  'home' => [
    'title' => 'Digital Services & API Platform',
    'alias' => '/home',
    'menu' => NULL,
    'body' => <<<'HTML'
<p class="mb-400">Welcome to the public digital services hub built on <strong>Drupal 11</strong> and the <strong>Government of Canada Design System (GCDS)</strong>. Explore our mission, browse active modernization projects, or jump straight into the <strong>Developer Portal</strong> to discover Red Hat Connectivity Link APIs.</p>

<gcds-grid columns-desktop="1fr 1fr 1fr" columns-tablet="1fr 1fr" columns="1fr" equal-row-height gap="300" class="mb-500">
  <gcds-card
    card-title="About the Platform"
    card-title-tag="h2"
    href="/about"
    badge="Overview"
    description="Learn how Drupal 11, GCDS, OpenShift, Red Hat Connectivity Link, and Keycloak fit together to deliver accessible external services."
  ></gcds-card>
  <gcds-card
    card-title="Digital Projects"
    card-title-tag="h2"
    href="/projects"
    badge="Initiatives"
    description="Explore active platform initiatives across registries, open climate and transit data, shared notifications, and AI/MCP pilots."
  ></gcds-card>
  <gcds-card
    card-title="Developer Portal"
    card-title-tag="h2"
    href="/developer-portal"
    badge="Public APIs"
    description="Browse published REST, gRPC, and MCP APIs, inspect rate-limit tiers and code samples, and sign in with Keycloak when ready to request credentials."
  ></gcds-card>
</gcds-grid>

<gcds-notice type="info" notice-title-tag="h2" notice-title="Public discovery, self-service API sign-up">
  <gcds-text>This site and the <a href="/developer-portal">Developer Portal API catalog</a> are completely public—no login is required to read documentation or compare usage tiers. You will only be asked to sign in with Keycloak when you are ready to request API credentials or manage applications.</gcds-text>
</gcds-notice>
HTML,
  ],
  'about' => [
    'title' => 'About',
    'alias' => '/about',
    'menu' => ['title' => 'About', 'weight' => 10],
    'body' => <<<'HTML'
<p class="mb-400">This site demonstrates an open, accessible public web presence paired with a reusable, theme-agnostic <strong>External API Developer Portal</strong> for <strong>Red Hat Connectivity Link (RHCL)</strong>.</p>

<h2>Architecture at a Glance</h2>
<ul>
  <li><strong>Drupal 11 + GCDS</strong>: Provides WCAG-aligned, bilingual-ready public content management and editorial workflows.</li>
  <li><strong>Reusable Developer Portal Module (<code>rhcl_portal</code>)</strong>: Packaged as a standalone custom Drupal module with zero theme lock-in, so any organization can add it to their Drupal instance regardless of theme.</li>
  <li><strong>Red Hat Connectivity Link (RHCL 1.5)</strong>: Enforces Kubernetes Gateway API routing, Authorino authentication policies, Limitador tiered rate limits, and MCP Gateway 1.0 policies.</li>
  <li><strong>Red Hat Build of Keycloak (RHBK 26)</strong>: Handles external developer Single Sign-On, Organizations, and OAuth 2.0 / OIDC token issuance when developers sign up for API credentials.</li>
</ul>

<p class="mt-400"><a href="/developer-portal">Explore the public Developer Portal →</a></p>
HTML,
  ],
  'projects' => [
    'title' => 'Projects',
    'alias' => '/projects',
    'menu' => ['title' => 'Projects', 'weight' => 20],
    'body' => <<<'HTML'
<p class="mb-400">Here are sample modernization projects publishing external APIs through Red Hat Connectivity Link on OpenShift. Click any project to inspect its live documentation in the Developer Portal.</p>

<gcds-grid columns-desktop="1fr 1fr" columns-tablet="1fr 1fr" columns="1fr" equal-row-height gap="300" class="mb-400">
  <gcds-card
    card-title="Business & Citizen Registry"
    card-title-tag="h2"
    href="/developer-portal/apis/registry-api"
    badge="OAuth 2.0 · GA"
    description="Authoritative entity lookup and partner attestation API secured by RHBK 26 JWT validation and tiered Limitador quotas."
  ></gcds-card>
  <gcds-card
    card-title="Open Weather & Transit Feeds"
    card-title-tag="h2"
    href="/developer-portal/apis/weather-alerts-api"
    badge="API Key · Open Data"
    description="Low-friction civic open-data feeds offering instant sandbox API Keys backed by RHCL devportal.kuadrant.io CRDs."
  ></gcds-card>
  <gcds-card
    card-title="Benefits & Shared Notifications"
    card-title-tag="h2"
    href="/developer-portal/apis/benefits-eligibility-api"
    badge="Partner Services"
    description="Organization-scoped eligibility evaluation and bilingual transactional messaging services for provincial and municipal partners."
  ></gcds-card>
  <gcds-card
    card-title="Public Guidance AI / MCP Pilot"
    card-title-tag="h2"
    href="/developer-portal/apis/knowledge-search-mcp"
    badge="MCP Gateway 1.0"
    description="Tool-level Model Context Protocol (MCP) server exposing curated public guidance to approved AI assistants with fine-grained RBAC."
  ></gcds-card>
</gcds-grid>

<p><a href="/developer-portal">View all published APIs in the Developer Portal →</a></p>
HTML,
  ],
];

$find_or_create_page = static function (string $key, array $spec) use ($node_storage, $alias_storage): Node {
  // Check existing path alias first.
  $aliases = $alias_storage->loadByProperties(['alias' => $spec['alias']]);
  $node = NULL;
  if ($aliases) {
    $alias_entity = reset($aliases);
    if (preg_match('#^/node/(\d+)$#', (string) $alias_entity->getPath(), $m)) {
      $node = $node_storage->load((int) $m[1]);
    }
  }

  // Reuse initial welcome node/1 as the Home page if present.
  if (!$node && $key === 'home') {
    $candidate = $node_storage->load(1);
    if ($candidate instanceof Node && $candidate->bundle() === 'page') {
      $node = $candidate;
    }
  }

  if (!$node) {
    $node = Node::create([
      'type' => 'page',
      'uid' => 1,
      'status' => 1,
    ]);
  }

  $node->setTitle($spec['title']);
  $node->set('body', [
    'value' => $spec['body'],
    'format' => 'full_html',
  ]);
  $node->setPublished();
  $node->set('path', ['alias' => $spec['alias']]);
  $node->save();

  return $node;
};

$front_node_id = NULL;
foreach ($pages as $key => $spec) {
  $node = $find_or_create_page($key, $spec);
  if ($key === 'home') {
    $front_node_id = (int) $node->id();
  }
  echo sprintf("Seeded page [%s]: /node/%d -> %s\n", $key, $node->id(), $spec['alias']);

  if (!empty($spec['menu'])) {
    $uri = 'entity:node/' . $node->id();
    $existing = $menu_storage->loadByProperties([
      'menu_name' => 'main',
      'link__uri' => $uri,
    ]);
    if ($existing) {
      $link = reset($existing);
      $link->set('title', $spec['menu']['title']);
      $link->set('weight', $spec['menu']['weight']);
      $link->save();
    }
    else {
      $link = MenuLinkContent::create([
        'title' => $spec['menu']['title'],
        'link' => ['uri' => $uri],
        'menu_name' => 'main',
        'weight' => $spec['menu']['weight'],
        'expanded' => FALSE,
      ]);
      $link->save();
    }
    echo sprintf("  Main menu link ensured: %s (weight %d)\n", $spec['menu']['title'], $spec['menu']['weight']);
  }
}

if ($front_node_id !== NULL) {
  \Drupal::configFactory()->getEditable('system.site')
    ->set('page.front', '/node/' . $front_node_id)
    ->save();
  echo sprintf("Set system.site page.front to /node/%d (/home)\n", $front_node_id);
}
