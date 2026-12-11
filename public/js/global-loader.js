/* From Uiverse.io by SchawnnahJ - https://uiverse.io/SchawnnahJ/tough-baboon-87 | MIT License, Copyright (c) SchawnnahJ */
(() => {
    'use strict';

    const OVERLAY_ID = 'hh_global_loader';
    const SHOW_DELAY_MS = 300;
    const DIRECTOR_MUTATION_DELAY_MS = 100;
    const DIRECTOR_INIT_DELAY_MS = 150;
    const DIRECTOR_INIT_TIMEOUT_MS = 2500;
    const HIDE_DEBOUNCE_MS = 120;
    let activeCount = 0;
    let initialLoadPending = false;
    let navigationPending = false;
    let initialDelayTimer = null;
    let navDelayTimer = null;
    let hideTimer = null;

    const getOverlay = () => document.getElementById(OVERLAY_ID);
    const getMutationDelayMs = () => 150;
    const isDirectorView = () => Boolean(document.body && document.body.dataset && document.body.dataset.portalRole === 'director');

    function escapeHtml(text) {
        return String(text ?? 'Loading…').replace(/[&<>"']/g, ch => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[ch]));
    }

    function inlineHtml(label = 'Loading…', compact = false) {
        const cls = compact ? 'hh-table-loader is-compact' : 'hh-table-loader';
        return `<div class="${cls}" role="status" aria-live="polite"><div class="hh-loader-stage" aria-hidden="true"><div class="hh-uiverse-loader"></div></div><span>${escapeHtml(label)}</span></div>`;
    }

    function getDirectorRoutePromises() {
        const path = String((window.location && window.location.pathname) || '').replace(/\/+$/, '');
        if (path.endsWith('/director/medical-records') || path.endsWith('/director/children-education')) {
            return [window.HopeHavenDatabase && window.HopeHavenDatabase.ready].filter(Boolean);
        }
        if (path.endsWith('/director/staff-volunteers') || path.endsWith('/director/register-staff') || path.endsWith('/director/profile')) {
            return [window.HopeHavenMysqlDatabase && window.HopeHavenMysqlDatabase.ready].filter(Boolean);
        }
        if (path.endsWith('/director/donations')) {
            return [window.HopeHavenMariadbDonations && window.HopeHavenMariadbDonations.ready].filter(Boolean);
        }
        if (path.endsWith('/director/inventory-requests')) {
            return [window.HopeHavenPgsqlInventory && window.HopeHavenPgsqlInventory.ready].filter(Boolean);
        }
        if (path.endsWith('/director/welfare-requests')) {
            return [window.HopeHavenSqlsrvWelfare && window.HopeHavenSqlsrvWelfare.ready].filter(Boolean);
        }
        if (path.endsWith('/director')) {
            return [
                window.HopeHavenDatabase && window.HopeHavenDatabase.ready,
                window.HopeHavenMysqlDatabase && window.HopeHavenMysqlDatabase.ready,
                window.HopeHavenMariadbDonations && window.HopeHavenMariadbDonations.ready,
                window.HopeHavenSqlsrvWelfare && window.HopeHavenSqlsrvWelfare.ready,
                window.HopeHavenPgsqlInventory && window.HopeHavenPgsqlInventory.ready,
            ].filter(Boolean);
        }
        return [];
    }

    function applyVisibility(visible) {
        const el = getOverlay();
        if (!el) return;
        el.classList.toggle('is-active', visible);
        el.setAttribute('aria-hidden', visible ? 'false' : 'true');
    }

    function sync(immediate = false) {
        const visible = initialLoadPending || navigationPending || activeCount > 0;
        if (visible) {
            if (hideTimer) {
                clearTimeout(hideTimer);
                hideTimer = null;
            }
            applyVisibility(true);
            return;
        }
        if (immediate) {
            if (hideTimer) {
                clearTimeout(hideTimer);
                hideTimer = null;
            }
            applyVisibility(false);
            return;
        }
        if (!hideTimer) {
            hideTimer = setTimeout(() => {
                hideTimer = null;
                if (!initialLoadPending && !navigationPending && activeCount === 0) {
                    applyVisibility(false);
                }
            }, HIDE_DEBOUNCE_MS);
        }
    }

    function show() {
        activeCount += 1;
        sync(true);
    }

    function hide() {
        activeCount = Math.max(0, activeCount - 1);
        sync(false);
    }

    function clearNavTimer() {
        if (navDelayTimer) {
            clearTimeout(navDelayTimer);
            navDelayTimer = null;
        }
        navigationPending = false;
    }

    function scheduleNavigationLoader() {
        clearNavTimer();
        navDelayTimer = setTimeout(() => {
            navDelayTimer = null;
            navigationPending = true;
            sync(true);
        }, SHOW_DELAY_MS);
    }

    function reset() {
        activeCount = 0;
        if (initialDelayTimer) {
            clearTimeout(initialDelayTimer);
            initialDelayTimer = null;
        }
        initialLoadPending = false;
        clearNavTimer();
        sync(true);
    }

    function track(promise, delayMs = SHOW_DELAY_MS) {
        let shown = false;
        const timer = setTimeout(() => {
            shown = true;
            show();
        }, delayMs);
        return Promise.resolve(promise).finally(() => {
            clearTimeout(timer);
            if (shown) hide();
        });
    }

    function shouldIgnoreUrl(url) {
        const str = String(url || '');
        return !str
            || str.includes('/development/revision')
            || str.includes('development-refresh');
    }

    function clearInitialLoad() {
        if (initialDelayTimer) {
            clearTimeout(initialDelayTimer);
            initialDelayTimer = null;
        }
        if (!initialLoadPending) return;
        initialLoadPending = false;
        sync(false);
    }

    if (document.readyState === 'loading') {
        initialDelayTimer = setTimeout(() => {
            initialDelayTimer = null;
            if (document.readyState === 'loading') {
                initialLoadPending = true;
                sync(true);
            }
        }, SHOW_DELAY_MS);
        document.addEventListener('DOMContentLoaded', clearInitialLoad, { once: true });
        setTimeout(clearInitialLoad, 2500);
    }

    window.addEventListener('pageshow', () => {
        clearNavTimer();
        if (document.readyState !== 'loading') {
            if (initialDelayTimer) {
                clearTimeout(initialDelayTimer);
                initialDelayTimer = null;
            }
            initialLoadPending = false;
        }
        if (isDirectorView()) {
            const routePromises = getDirectorRoutePromises();
            if (routePromises.length > 0) {
                track(
                    Promise.race([
                        Promise.allSettled(routePromises),
                        new Promise((resolve) => setTimeout(resolve, DIRECTOR_INIT_TIMEOUT_MS)),
                    ]),
                    DIRECTOR_INIT_DELAY_MS
                );
            }
        }
        sync(true);
    });

    // Show loader only when same-origin page navigation takes longer than 300ms
    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const link = event.target?.closest?.('a[href]');
        if (!link) return;
        const rawHref = link.getAttribute('href') || '';
        if (!rawHref || rawHref.startsWith('#') || /^(mailto:|tel:|javascript:)/i.test(rawHref)) return;
        if (link.hasAttribute('download') || (link.target && link.target.toLowerCase() === '_blank')) return;

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.href);
        } catch (_) {
            return;
        }
        if (targetUrl.origin !== window.location.origin) return;
        if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search && targetUrl.hash) {
            return;
        }

        scheduleNavigationLoader();
    }, false);

    // Show loader only when standard full-page form submission takes longer than 300ms
    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!form || (form.target && form.target.toLowerCase() === '_blank')) return;
        scheduleNavigationLoader();
    }, false);

    // Track only slow mutating fetch updates (GET snapshot syncs run quietly in background)
    if (typeof window.fetch === 'function') {
        const nativeFetch = window.fetch.bind(window);
        window.fetch = function (resource, init) {
            const url = typeof resource === 'string' ? resource : (resource && resource.url) || '';
            const method = String((init && init.method) || (resource && resource.method) || 'GET').toUpperCase();
            if (method === 'GET' || method === 'HEAD' || shouldIgnoreUrl(url)) {
                return nativeFetch(resource, init);
            }

            let shown = false;
            const delayTimer = setTimeout(() => {
                shown = true;
                show();
            }, getMutationDelayMs());

            try {
                return nativeFetch(resource, init).finally(() => {
                    clearTimeout(delayTimer);
                    if (shown) hide();
                });
            } catch (err) {
                clearTimeout(delayTimer);
                if (shown) hide();
                throw err;
            }
        };
    }

    // Track only slow mutating jQuery AJAX updates if jQuery is present
    document.addEventListener('DOMContentLoaded', () => {
        if (window.jQuery && typeof window.jQuery === 'function') {
            window.jQuery(document).ajaxSend((_event, jqxhr, settings) => {
                const method = String((settings && (settings.type || settings.method)) || 'GET').toUpperCase();
                if (method === 'GET' || method === 'HEAD' || shouldIgnoreUrl(settings && settings.url)) return;
                if (jqxhr) {
                    jqxhr._hhLoaderShown = false;
                    jqxhr._hhLoaderTimer = setTimeout(() => {
                        jqxhr._hhLoaderShown = true;
                        show();
                    }, getMutationDelayMs());
                }
            });
            window.jQuery(document).ajaxComplete((_event, jqxhr) => {
                if (jqxhr) {
                    if (jqxhr._hhLoaderTimer) {
                        clearTimeout(jqxhr._hhLoaderTimer);
                        jqxhr._hhLoaderTimer = null;
                    }
                    if (jqxhr._hhLoaderShown) {
                        jqxhr._hhLoaderShown = false;
                        hide();
                    }
                }
            });
        }
        if (isDirectorView()) {
            const routePromises = getDirectorRoutePromises();
            if (routePromises.length > 0) {
                track(
                    Promise.race([
                        Promise.allSettled(routePromises),
                        new Promise((resolve) => setTimeout(resolve, DIRECTOR_INIT_TIMEOUT_MS)),
                    ]),
                    DIRECTOR_INIT_DELAY_MS
                );
            }
        }
        sync(true);
    });

    window.HopeHavenLoader = { show, hide, reset, track, inlineHtml };
})();
