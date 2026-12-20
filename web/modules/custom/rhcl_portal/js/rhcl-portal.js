/**
 * @file
 * Client-side interactions for the RHCL Developer Portal.
 *
 * Uses vanilla JavaScript and Drupal.behaviors with core/once so the module
 * has zero framework or theme dependencies. Calls Drupal's authenticated,
 * CSRF-protected proxy routes to portalapi when running in live Bridge mode.
 */

(function (Drupal, once, drupalSettings) {
  'use strict';

  function getPortalSettings() {
    return (drupalSettings && drupalSettings.rhclPortal) ? drupalSettings.rhclPortal : { live: false };
  }

  function generateMockSecret(prefix) {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    let token = '';
    for (let i = 0; i < 28; i++) {
      token += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return `${prefix}_${token}`;
  }

  /**
   * Live search and facet filtering on the API Discovery catalog page.
   */
  Drupal.behaviors.rhclPortalCatalogFilter = {
    attach(context) {
      once('rhcl-catalog-filter', '[data-rhcl-catalog]', context).forEach((root) => {
        const searchInput = root.querySelector('[data-rhcl-search]');
        const filterSelects = Array.from(root.querySelectorAll('[data-rhcl-filter]'));
        const cards = Array.from(root.querySelectorAll('[data-rhcl-card]'));
        const countEl = root.querySelector('[data-rhcl-results-count]');
        const emptyEl = root.querySelector('[data-rhcl-empty-state]');
        const gridEl = root.querySelector('[data-rhcl-api-grid]');
        const resetButtons = Array.from(root.querySelectorAll('[data-rhcl-reset-filters]'));
        const form = root.querySelector('[data-rhcl-filter-form]');

        if (form) {
          form.addEventListener('submit', (e) => e.preventDefault());
        }

        const applyFilters = () => {
          const query = (searchInput?.value || '').trim().toLowerCase();
          const active = {};
          filterSelects.forEach((sel) => {
            active[sel.dataset.rhclFilter] = sel.value;
          });

          let visibleCount = 0;
          cards.forEach((card) => {
            const matchesSearch = !query || (card.dataset.search || '').includes(query);
            const matchesCategory = !active.category || card.dataset.category === active.category;
            const matchesAuth = !active.auth || card.dataset.auth === active.auth;
            const matchesLifecycle = !active.lifecycle || card.dataset.lifecycle === active.lifecycle;
            const matchesProtocol = !active.protocol || card.dataset.protocol === active.protocol;

            const show = matchesSearch && matchesCategory && matchesAuth && matchesLifecycle && matchesProtocol;
            card.hidden = !show;
            if (show) {
              visibleCount++;
            }
          });

          if (countEl) {
            countEl.textContent = Drupal.t('Showing @count of @total published APIs', {
              '@count': visibleCount,
              '@total': cards.length,
            });
          }
          if (emptyEl) {
            emptyEl.hidden = visibleCount > 0;
          }
          if (gridEl) {
            gridEl.hidden = visibleCount === 0;
          }
        };

        if (searchInput) {
          searchInput.addEventListener('input', applyFilters);
        }
        filterSelects.forEach((sel) => sel.addEventListener('change', applyFilters));
        resetButtons.forEach((btn) => {
          btn.addEventListener('click', () => {
            if (searchInput) {
              searchInput.value = '';
            }
            filterSelects.forEach((sel) => {
              sel.value = '';
            });
            applyFilters();
            if (searchInput) {
              searchInput.focus();
            }
          });
        });
      });
    },
  };

  /**
   * Copy-to-clipboard buttons across portal pages.
   */
  Drupal.behaviors.rhclPortalCopy = {
    attach(context) {
      once('rhcl-copy', '[data-rhcl-copy]', context).forEach((btn) => {
        btn.addEventListener('click', async () => {
          const text = btn.getAttribute('data-rhcl-copy') || '';
          const original = btn.textContent;
          try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
              await navigator.clipboard.writeText(text);
            }
            btn.textContent = Drupal.t('Copied!');
          }
          catch (err) {
            btn.textContent = Drupal.t('Copy failed');
          }
          window.setTimeout(() => {
            btn.textContent = original;
          }, 1800);
        });
      });
    },
  };

  /**
   * Quickstart code snippet tabs on the API detail page.
   */
  Drupal.behaviors.rhclPortalTabs = {
    attach(context) {
      once('rhcl-tabs', '[data-rhcl-tabs]', context).forEach((wrapper) => {
        const tabs = Array.from(wrapper.querySelectorAll('[data-rhcl-tab]'));
        const panels = Array.from(wrapper.querySelectorAll('[data-rhcl-tab-panel]'));

        tabs.forEach((tab) => {
          tab.addEventListener('click', () => {
            const target = tab.dataset.rhclTab;
            tabs.forEach((t) => {
              const isSelected = t === tab;
              t.classList.toggle('is-active', isSelected);
              t.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
            panels.forEach((panel) => {
              panel.hidden = panel.dataset.rhclTabPanel !== target;
            });
          });
        });
      });
    },
  };

  /**
   * "Request API Access" flow on the API detail page (Live Bridge or Mock).
   */
  Drupal.behaviors.rhclPortalSubscribe = {
    attach(context) {
      once('rhcl-subscribe', '[data-rhcl-subscribe-form]', context).forEach((form) => {
        const cfg = getPortalSettings();
        const appSelect = form.querySelector('#rhcl-sub-app');
        const newAppWrap = form.querySelector('[data-rhcl-new-app-wrap]');
        const newAppInput = form.querySelector('#rhcl-sub-new-app');
        const tierSelect = form.querySelector('[data-rhcl-tier-select]');
        const notesInput = form.querySelector('#rhcl-sub-notes');
        const submitBtn = form.querySelector('[data-rhcl-subscribe-submit]');
        const panel = form.closest('.rhcl-portal__panel');
        const autoBox = panel?.querySelector('[data-rhcl-subscribe-auto]');
        const manualBox = panel?.querySelector('[data-rhcl-subscribe-manual]');
        const errorBox = panel?.querySelector('[data-rhcl-subscribe-error]');
        const errorMsg = panel?.querySelector('[data-rhcl-sub-error-msg]');

        if (appSelect && newAppWrap) {
          const syncNewAppVisibility = () => {
            const isNew = appSelect.value === '__new__';
            newAppWrap.hidden = !isNew;
            if (newAppInput) {
              newAppInput.required = isNew;
            }
          };
          appSelect.addEventListener('change', syncNewAppVisibility);
          syncNewAppVisibility();
        }

        const showError = (msg) => {
          if (errorBox && errorMsg) {
            errorMsg.textContent = msg;
            errorBox.hidden = false;
            errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
        };

        form.addEventListener('submit', async (e) => {
          e.preventDefault();
          const selectedOpt = tierSelect?.selectedOptions?.[0];
          const tierCode = tierSelect?.value || 'free';
          const tierName = selectedOpt?.dataset.tierName || tierCode;
          const tierRate = selectedOpt?.dataset.tierRate || '';
          const approval = selectedOpt?.dataset.tierApproval || 'Manual';
          const apiName = form.dataset.apiName || 'API';
          const apiSlug = form.dataset.apiSlug || 'api';
          const authType = form.dataset.authType || 'apikey';
          const isNewApp = !appSelect || appSelect.value === '__new__';
          const selectedAppOpt = appSelect?.selectedOptions?.[0];
          const appName = isNewApp
            ? (newAppInput?.value.trim() || '')
            : (selectedAppOpt?.dataset.appName || selectedAppOpt?.textContent || appSelect.value);
          const appId = isNewApp ? '' : (appSelect?.value || '');
          const notes = notesInput?.value.trim() || '';

          if (autoBox) {
            autoBox.hidden = true;
          }
          if (manualBox) {
            manualBox.hidden = true;
          }
          if (errorBox) {
            errorBox.hidden = true;
          }

          if (cfg.live) {
            if (isNewApp && !appName) {
              showError(Drupal.t('Please enter a name for your new application.'));
              return;
            }
            const origLabel = submitBtn?.textContent;
            if (submitBtn) {
              submitBtn.disabled = true;
              submitBtn.textContent = Drupal.t('Provisioning...');
            }
            try {
              const resp = await fetch(cfg.endpoints.subscribe, {
                method: 'POST',
                headers: {
                  'Content-Type': 'application/json',
                  'X-CSRF-Token': cfg.csrfToken || '',
                },
                body: JSON.stringify({
                  api_slug: apiSlug,
                  tier: tierCode,
                  app_id: appId || undefined,
                  app_name: appName || undefined,
                  app_description: notes || undefined,
                  use_case: notes || undefined,
                  environment: 'Sandbox',
                }),
              });
              const data = await resp.json().catch(() => ({}));
              if (!resp.ok) {
                showError(data.message || Drupal.t('Provisioning failed (HTTP @code).', { '@code': resp.status }));
                return;
              }

              if (autoBox) {
                const heading = autoBox.querySelector('[data-rhcl-sub-heading]');
                const summary = autoBox.querySelector('[data-rhcl-sub-summary]');
                const notice = autoBox.querySelector('[data-rhcl-sub-notice]');
                const idLabel = autoBox.querySelector('[data-rhcl-cred-id-label]');
                const idVal = autoBox.querySelector('[data-rhcl-cred-id]');
                const secLabel = autoBox.querySelector('[data-rhcl-cred-secret-label]');
                const secVal = autoBox.querySelector('[data-rhcl-cred-secret]');
                const copyBtn = autoBox.querySelector('[data-rhcl-copy-secret-btn]');

                const statusLabel = data.status || 'Pending Approval';
                if (heading) {
                  heading.textContent = statusLabel === 'Approved'
                    ? Drupal.t('Access Provisioned & Active')
                    : Drupal.t('APIKey Created — @status', { '@status': statusLabel });
                }
                if (summary) {
                  summary.textContent = Drupal.t('@app -> @api (@tier tier). Header: @hdr', {
                    '@app': data.app_name || appName,
                    '@api': apiName,
                    '@tier': tierName,
                    '@hdr': data.auth_header || 'Authorization: APIKEY <key>',
                  });
                }
                if (notice && data.notice) {
                  notice.textContent = data.notice;
                }
                if (idLabel) {
                  idLabel.textContent = Drupal.t('RHCL APIKey CR Name');
                }
                if (idVal) {
                  idVal.textContent = data.subscription_id || '';
                }
                const secret = data.api_key || data.client_secret || '';
                if (secLabel) {
                  secLabel.textContent = Drupal.t('One-Time API Key (@hdr)', { '@hdr': data.auth_header || 'APIKey' });
                }
                if (secVal) {
                  secVal.textContent = secret;
                }
                if (copyBtn) {
                  copyBtn.setAttribute('data-rhcl-copy', secret);
                }
                autoBox.hidden = false;
                autoBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
              }
            }
            catch (err) {
              showError(Drupal.t('Network error contacting Drupal portal backend: @err', { '@err': err.message }));
            }
            finally {
              if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = origLabel;
              }
            }
            return;
          }

          // Fallback mock behavior when running without portalapi.
          if (approval === 'Automatic' && autoBox) {
            const summary = autoBox.querySelector('[data-rhcl-sub-summary]');
            const idLabel = autoBox.querySelector('[data-rhcl-cred-id-label]');
            const idVal = autoBox.querySelector('[data-rhcl-cred-id]');
            const secLabel = autoBox.querySelector('[data-rhcl-cred-secret-label]');
            const secVal = autoBox.querySelector('[data-rhcl-cred-secret]');
            const copyBtn = autoBox.querySelector('[data-rhcl-copy-secret-btn]');

            if (summary) {
              summary.textContent = Drupal.t('@app is now subscribed to @api on the @tier tier (@rate).', {
                '@app': appName || Drupal.t('New App'),
                '@api': apiName,
                '@tier': tierName,
                '@rate': tierRate,
              });
            }
            const secret = generateMockSecret(authType === 'apikey' ? 'rhcl_ak_mock' : 'rhbk_sec_mock');
            if (idLabel) {
              idLabel.textContent = authType === 'apikey' ? Drupal.t('APIKey CR Name') : Drupal.t('Keycloak Client ID');
            }
            if (idVal) {
              idVal.textContent = authType === 'apikey' ? `${apiSlug}-sandbox-key` : `org-${apiSlug}-sandbox`;
            }
            if (secLabel) {
              secLabel.textContent = authType === 'apikey' ? Drupal.t('One-Time API Key') : Drupal.t('One-Time Client Secret');
            }
            if (secVal) {
              secVal.textContent = secret;
            }
            if (copyBtn) {
              copyBtn.setAttribute('data-rhcl-copy', secret);
            }
            autoBox.hidden = false;
            autoBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
          else if (manualBox) {
            const summary = manualBox.querySelector('[data-rhcl-sub-manual-summary]');
            if (summary) {
              summary.textContent = Drupal.t('Request queued for @app -> @api (@tier tier, @rate). Status: Pending Approval.', {
                '@app': appName || Drupal.t('New App'),
                '@api': apiName,
                '@tier': tierName,
                '@rate': tierRate,
              });
            }
            manualBox.hidden = false;
            manualBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
        });
      });
    },
  };

  /**
   * Secret rotation, subscription revocation, and application deletion on My Applications page.
   */
  Drupal.behaviors.rhclPortalMyApps = {
    attach(context) {
      once('rhcl-my-apps', '[data-rhcl-my-apps]', context).forEach((root) => {
        const cfg = getPortalSettings();
        const feedback = root.querySelector('[data-rhcl-app-feedback]');
        const fbTitle = root.querySelector('[data-rhcl-app-feedback-title]');
        const fbBody = root.querySelector('[data-rhcl-app-feedback-body]');
        const fbSecretWrap = root.querySelector('[data-rhcl-app-secret-wrap]');
        const fbSecretVal = root.querySelector('[data-rhcl-app-secret-val]');
        const fbSecretCopy = root.querySelector('[data-rhcl-app-secret-copy]');
        const dismissBtn = root.querySelector('[data-rhcl-dismiss-feedback]');

        const showFeedback = (title, body, secret, isError = false) => {
          if (!feedback) {
            return;
          }
          feedback.classList.toggle('rhcl-portal__callout--success', !isError);
          feedback.classList.toggle('rhcl-portal__callout--info', isError);
          if (fbTitle) {
            fbTitle.textContent = title;
          }
          if (fbBody) {
            fbBody.textContent = body;
          }
          if (fbSecretWrap && fbSecretVal) {
            if (secret) {
              fbSecretVal.textContent = secret;
              if (fbSecretCopy) {
                fbSecretCopy.setAttribute('data-rhcl-copy', secret);
              }
              fbSecretWrap.hidden = false;
            }
            else {
              fbSecretWrap.hidden = true;
            }
          }
          feedback.hidden = false;
          feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        };

        if (dismissBtn && feedback) {
          dismissBtn.addEventListener('click', () => {
            feedback.hidden = true;
          });
        }

        root.addEventListener('click', async (e) => {
          const rotateBtn = e.target.closest('[data-rhcl-rotate-secret]');
          if (rotateBtn) {
            const appId = rotateBtn.dataset.appId || '';
            const appName = rotateBtn.dataset.appName || 'Application';
            const subId = rotateBtn.dataset.subId || '';
            const apiSlug = rotateBtn.dataset.apiSlug || '';

            if (!cfg.live) {
              showFeedback(
                Drupal.t('Credential Rotated (Mock): @app', { '@app': appName }),
                Drupal.t('Simulated rotation for @sub.', { '@sub': subId }),
                generateMockSecret('rhcl_rot_mock'),
              );
              return;
            }

            rotateBtn.disabled = true;
            try {
              const url = `${cfg.endpoints.appsBase}/${encodeURIComponent(appId)}/subscriptions/${encodeURIComponent(subId)}/rotate`;
              const resp = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-Token': cfg.csrfToken || '' },
              });
              const data = await resp.json().catch(() => ({}));
              if (!resp.ok) {
                showFeedback(Drupal.t('Rotation Failed'), data.message || `HTTP ${resp.status}`, '', true);
                return;
              }
              const row = rotateBtn.closest('[data-rhcl-sub-row]');
              const previewEl = row?.querySelector('[data-rhcl-sub-preview]');
              if (previewEl && data.key_preview) {
                previewEl.textContent = data.key_preview;
              }
              showFeedback(
                Drupal.t('API Key Rotated: @app (@api)', { '@app': appName, '@api': apiSlug }),
                data.notice || Drupal.t('Save this new API key now — it will not be shown again.'),
                data.api_key || data.client_secret || '',
              );
            }
            catch (err) {
              showFeedback(Drupal.t('Rotation Failed'), err.message, '', true);
            }
            finally {
              rotateBtn.disabled = false;
            }
            return;
          }

          const revokeBtn = e.target.closest('[data-rhcl-revoke-sub]');
          if (revokeBtn && cfg.live) {
            const appId = revokeBtn.dataset.appId || '';
            const subId = revokeBtn.dataset.subId || '';
            const apiSlug = revokeBtn.dataset.apiSlug || '';
            if (!window.confirm(Drupal.t('Revoke access to @api and delete its RHCL APIKey?', { '@api': apiSlug }))) {
              return;
            }
            revokeBtn.disabled = true;
            try {
              const url = `${cfg.endpoints.appsBase}/${encodeURIComponent(appId)}/subscriptions/${encodeURIComponent(subId)}`;
              const resp = await fetch(url, {
                method: 'DELETE',
                headers: { 'X-CSRF-Token': cfg.csrfToken || '' },
              });
              const data = await resp.json().catch(() => ({}));
              if (!resp.ok) {
                showFeedback(Drupal.t('Revocation Failed'), data.message || `HTTP ${resp.status}`, '', true);
                return;
              }
              const row = revokeBtn.closest('[data-rhcl-sub-row]');
              if (row) {
                row.remove();
              }
              showFeedback(
                Drupal.t('Subscription Revoked: @api', { '@api': apiSlug }),
                Drupal.t('The RHCL APIKey CR and backing consumer Secret have been deleted.'),
                '',
              );
            }
            catch (err) {
              showFeedback(Drupal.t('Revocation Failed'), err.message, '', true);
            }
            finally {
              revokeBtn.disabled = false;
            }
            return;
          }

          const deleteAppBtn = e.target.closest('[data-rhcl-delete-app]');
          if (deleteAppBtn && cfg.live) {
            const appId = deleteAppBtn.dataset.appId || '';
            const appName = deleteAppBtn.dataset.appName || appId;
            if (!window.confirm(Drupal.t('Delete application "@app" and revoke all of its API keys?', { '@app': appName }))) {
              return;
            }
            deleteAppBtn.disabled = true;
            try {
              const url = `${cfg.endpoints.appsBase}/${encodeURIComponent(appId)}`;
              const resp = await fetch(url, {
                method: 'DELETE',
                headers: { 'X-CSRF-Token': cfg.csrfToken || '' },
              });
              const data = await resp.json().catch(() => ({}));
              if (!resp.ok) {
                showFeedback(Drupal.t('Delete Failed'), data.message || `HTTP ${resp.status}`, '', true);
                return;
              }
              const card = deleteAppBtn.closest('[data-rhcl-app-card]');
              if (card) {
                card.remove();
              }
              showFeedback(
                Drupal.t('Application Deleted: @app', { '@app': appName }),
                Drupal.t('All APIKey CRs and backing consumer Secrets for this application have been removed.'),
                '',
              );
            }
            catch (err) {
              showFeedback(Drupal.t('Delete Failed'), err.message, '', true);
            }
            finally {
              deleteAppBtn.disabled = false;
            }
          }
        });
      });
    },
  };
})(Drupal, once, drupalSettings);
