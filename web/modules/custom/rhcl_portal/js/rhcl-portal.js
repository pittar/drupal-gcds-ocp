/**
 * @file
 * Client-side interactions for the RHCL Developer Portal UI preview.
 *
 * Uses vanilla JavaScript and Drupal.behaviors with core/once so the module
 * has zero framework or theme dependencies.
 */

(function (Drupal, once) {
  'use strict';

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
   * Mock "Request API Access" flow on the API detail page.
   */
  Drupal.behaviors.rhclPortalSubscribe = {
    attach(context) {
      once('rhcl-subscribe', '[data-rhcl-subscribe-form]', context).forEach((form) => {
        const appSelect = form.querySelector('#rhcl-sub-app');
        const newAppWrap = form.querySelector('[data-rhcl-new-app-wrap]');
        const newAppInput = form.querySelector('#rhcl-sub-new-app');
        const tierSelect = form.querySelector('[data-rhcl-tier-select]');
        const panel = form.closest('.rhcl-portal__panel');
        const autoBox = panel?.querySelector('[data-rhcl-subscribe-auto]');
        const manualBox = panel?.querySelector('[data-rhcl-subscribe-manual]');

        if (appSelect && newAppWrap) {
          appSelect.addEventListener('change', () => {
            const isNew = appSelect.value === '__new__';
            newAppWrap.hidden = !isNew;
            if (newAppInput) {
              newAppInput.required = isNew;
            }
          });
        }

        form.addEventListener('submit', (e) => {
          e.preventDefault();
          const selectedOpt = tierSelect?.selectedOptions?.[0];
          const tierName = selectedOpt?.dataset.tierName || 'Bronze';
          const tierRate = selectedOpt?.dataset.tierRate || '';
          const approval = selectedOpt?.dataset.tierApproval || 'Manual';
          const apiName = form.dataset.apiName || 'API';
          const apiSlug = form.dataset.apiSlug || 'api';
          const authType = form.dataset.authType || 'oauth2';
          const appName = appSelect?.value === '__new__'
            ? (newAppInput?.value.trim() || Drupal.t('New Partner App'))
            : (appSelect?.value || Drupal.t('Selected App'));

          if (autoBox) {
            autoBox.hidden = true;
          }
          if (manualBox) {
            manualBox.hidden = true;
          }

          if (approval === 'Automatic' && autoBox) {
            const summary = autoBox.querySelector('[data-rhcl-sub-summary]');
            const idLabel = autoBox.querySelector('[data-rhcl-cred-id-label]');
            const idVal = autoBox.querySelector('[data-rhcl-cred-id]');
            const secLabel = autoBox.querySelector('[data-rhcl-cred-secret-label]');
            const secVal = autoBox.querySelector('[data-rhcl-cred-secret]');

            if (summary) {
              summary.textContent = Drupal.t('@app is now subscribed to @api on the @tier tier (@rate).', {
                '@app': appName,
                '@api': apiName,
                '@tier': tierName,
                '@rate': tierRate,
              });
            }
            if (authType === 'apikey') {
              if (idLabel) {
                idLabel.textContent = Drupal.t('APIKey CR Name');
              }
              if (idVal) {
                idVal.textContent = `${apiSlug}-sandbox-key`;
              }
              if (secLabel) {
                secLabel.textContent = Drupal.t('One-Time API Key (Authorization: APIKEY ...)');
              }
              if (secVal) {
                secVal.textContent = generateMockSecret('rhcl_ak_mock');
              }
            }
            else {
              if (idLabel) {
                idLabel.textContent = Drupal.t('Keycloak Client ID');
              }
              if (idVal) {
                idVal.textContent = `org-ontario-health-${apiSlug}-sandbox`;
              }
              if (secLabel) {
                secLabel.textContent = Drupal.t('One-Time Client Secret');
              }
              if (secVal) {
                secVal.textContent = generateMockSecret('rhbk_sec_mock');
              }
            }
            autoBox.hidden = false;
            autoBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
          else if (manualBox) {
            const summary = manualBox.querySelector('[data-rhcl-sub-manual-summary]');
            if (summary) {
              summary.textContent = Drupal.t('Request queued for @app -> @api (@tier tier, @rate). Status: Pending Approval.', {
                '@app': appName,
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
   * Mock application creation & secret rotation on My Applications page.
   */
  Drupal.behaviors.rhclPortalMyApps = {
    attach(context) {
      once('rhcl-my-apps', '[data-rhcl-my-apps]', context).forEach((root) => {
        const createPanel = root.querySelector('[data-rhcl-create-app-panel]');
        const createForm = root.querySelector('[data-rhcl-create-app-form]');
        const toggleButtons = Array.from(root.querySelectorAll('[data-rhcl-toggle-create-app]'));
        const feedback = root.querySelector('[data-rhcl-app-feedback]');
        const fbTitle = root.querySelector('[data-rhcl-app-feedback-title]');
        const fbBody = root.querySelector('[data-rhcl-app-feedback-body]');
        const fbSecretWrap = root.querySelector('[data-rhcl-app-secret-wrap]');
        const fbSecretVal = root.querySelector('[data-rhcl-app-secret-val]');
        const dismissBtn = root.querySelector('[data-rhcl-dismiss-feedback]');
        const appList = root.querySelector('[data-rhcl-app-list]');

        const showFeedback = (title, body, secret) => {
          if (!feedback) {
            return;
          }
          if (fbTitle) {
            fbTitle.textContent = title;
          }
          if (fbBody) {
            fbBody.textContent = body;
          }
          if (fbSecretWrap && fbSecretVal) {
            if (secret) {
              fbSecretVal.textContent = secret;
              fbSecretWrap.hidden = false;
            }
            else {
              fbSecretWrap.hidden = true;
            }
          }
          feedback.hidden = false;
          feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        };

        toggleButtons.forEach((btn) => {
          btn.addEventListener('click', () => {
            if (createPanel) {
              createPanel.hidden = !createPanel.hidden;
            }
          });
        });

        if (dismissBtn && feedback) {
          dismissBtn.addEventListener('click', () => {
            feedback.hidden = true;
          });
        }

        root.addEventListener('click', (e) => {
          const rotateBtn = e.target.closest('[data-rhcl-rotate-secret]');
          if (!rotateBtn) {
            return;
          }
          const appName = rotateBtn.dataset.appName || 'Application';
          const clientId = rotateBtn.dataset.clientId || '';
          showFeedback(
            Drupal.t('Credential Rotated (Mock): @app', { '@app': appName }),
            Drupal.t('Simulated rotation for @cid. In production, the Provisioning Bridge invalidates the previous credential in RHBK 26 / RHCL and returns this new secret once.', {
              '@cid': clientId,
            }),
            generateMockSecret('rhbk_rot_mock'),
          );
        });

        if (createForm && appList) {
          createForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const name = createForm.querySelector('#rhcl-new-app-name')?.value.trim();
            const env = createForm.querySelector('#rhcl-new-app-env')?.value || 'Sandbox';
            const authLabel = createForm.querySelector('#rhcl-new-app-auth')?.value || 'OAuth 2.0 / JWT';
            const desc = createForm.querySelector('#rhcl-new-app-desc')?.value.trim() || Drupal.t('Mock application created during UI preview.');
            if (!name) {
              return;
            }

            const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'custom-app';
            const clientId = `org-ontario-health-${slug}-${env.toLowerCase()}`;
            const authType = authLabel.includes('API Key') ? 'apikey' : 'oauth2';

            const article = document.createElement('article');
            article.className = 'rhcl-portal__panel rhcl-portal__app-card';
            article.innerHTML = `
              <div class="rhcl-portal__app-header">
                <div>
                  <div class="rhcl-portal__pills">
                    <span class="rhcl-portal__pill rhcl-portal__pill--success">${Drupal.t('Active (Preview)')}</span>
                    <span class="rhcl-portal__pill rhcl-portal__pill--protocol">${Drupal.checkPlain(env)}</span>
                    <span class="rhcl-portal__pill rhcl-portal__pill--auth-${authType}">${Drupal.checkPlain(authLabel)}</span>
                  </div>
                  <h3 class="rhcl-portal__app-title">${Drupal.checkPlain(name)}</h3>
                  <p class="rhcl-portal__muted">${Drupal.checkPlain(desc)}</p>
                </div>
                <div class="rhcl-portal__app-actions">
                  <button type="button" class="rhcl-portal__btn rhcl-portal__btn--secondary rhcl-portal__btn--sm" data-rhcl-rotate-secret data-app-name="${Drupal.checkPlain(name)}" data-client-id="${Drupal.checkPlain(clientId)}">${Drupal.t('Rotate Secret (Mock)')}</button>
                </div>
              </div>
              <div class="rhcl-portal__cred-strip">
                <div>
                  <span class="rhcl-portal__secret-label">${authType === 'oauth2' ? Drupal.t('Keycloak Client ID') : Drupal.t('API Key Reference')}</span>
                  <code>${Drupal.checkPlain(clientId)}</code>
                </div>
                <div>
                  <span class="rhcl-portal__secret-label">${Drupal.t('Subscriptions')}</span>
                  <span>${Drupal.t('None yet — browse Discover APIs to subscribe')}</span>
                </div>
              </div>
            `;
            appList.prepend(article);

            createForm.reset();
            if (createPanel) {
              createPanel.hidden = true;
            }
            showFeedback(
              Drupal.t('Application Registered (Mock): @app', { '@app': name }),
              Drupal.t('Added to this browser preview session. When connected to the Provisioning Bridge, this creates a Keycloak client or RHCL consumer entry.'),
              generateMockSecret(authType === 'oauth2' ? 'rhbk_sec_mock' : 'rhcl_ak_mock'),
            );
          });
        }
      });
    },
  };
})(Drupal, once);
