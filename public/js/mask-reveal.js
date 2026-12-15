(() => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (
        (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
        typeof IntersectionObserver === 'undefined'
    ) {
        return;
    }

    document.documentElement.classList.add('hh-mask-ready');

    const TARGET_SELECTOR = [
        '[data-mask-reveal]',
        '.login-story',
        '.login-panel',
        '.hero-content',
        '.section-header',
        '.stat-card',
        '.kpi-card',
        '.dashboard-card',
        '.portal-card',
        '.card',
        '.child-card',
        '.feature-card',
        '.story-card',
        'main section > h1',
        'main section > h2',
        '.page-header',
    ].join(', ');

    const SKIP_ANCESTORS = 'header, nav, aside.sidebar, .sidebar, .modal, .modal-overlay, [role="dialog"]';
    const observed = new WeakSet();

    function shouldSkip(el) {
        if (!(el instanceof HTMLElement)) {
            return true;
        }
        if (observed.has(el) || el.classList.contains('is-revealed') || el.classList.contains('hh-mask-done')) {
            return true;
        }
        if (el.closest(SKIP_ANCESTORS) || el.hasAttribute('hidden')) {
            return true;
        }
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') {
            return true;
        }
        if (el.parentElement) {
            const parentStyle = window.getComputedStyle(el.parentElement);
            if (parentStyle.columnCount && parentStyle.columnCount !== 'auto') {
                return true;
            }
        }
        return false;
    }

    function revealElement(el, delayMs) {
        if (el.classList.contains('is-revealed')) {
            return;
        }
        el.style.setProperty('--hh-mask-delay', `${delayMs}ms`);
        el.classList.add('is-revealed');

        window.setTimeout(() => {
            el.classList.add('hh-mask-done');
        }, 850 + delayMs);
    }

    const observer = new IntersectionObserver(
        (entries) => {
            let batchIndex = 0;
            for (const entry of entries) {
                if (!entry.isIntersecting) {
                    continue;
                }
                const el = entry.target;
                observer.unobserve(el);
                const delay = Math.min(batchIndex * 65, 360);
                batchIndex++;
                revealElement(el, delay);
            }
        },
        {
            threshold: 0.05,
            rootMargin: '0px 0px -20px 0px',
        }
    );

    function collectAndObserve() {
        const candidates = document.querySelectorAll(TARGET_SELECTOR);
        const viewportH = window.innerHeight || document.documentElement.clientHeight || 800;
        let aboveFoldIdx = 0;

        candidates.forEach((el) => {
            if (shouldSkip(el)) {
                return;
            }
            observed.add(el);
            el.classList.add('hh-mask-item');

            const rect = el.getBoundingClientRect();
            if (rect.width > 0 && rect.height > 0 && rect.top < viewportH * 0.95 && rect.bottom > 0) {
                const delay = Math.min(aboveFoldIdx * 65, 360);
                aboveFoldIdx++;
                window.requestAnimationFrame(() => revealElement(el, delay));
            } else {
                observer.observe(el);
            }
        });
    }

    function revealVisibleInViewport() {
        const viewportH = window.innerHeight || document.documentElement.clientHeight || 800;
        let idx = 0;
        document.querySelectorAll('.hh-mask-item:not(.is-revealed)').forEach((el) => {
            const rect = el.getBoundingClientRect();
            if (rect.width > 0 && rect.height > 0 && rect.top < viewportH * 0.98) {
                observer.unobserve(el);
                revealElement(el, Math.min(idx * 50, 300));
                idx++;
            }
        });
    }

    let mutationTimer = null;
    function scheduleRefresh() {
        if (mutationTimer !== null) {
            window.clearTimeout(mutationTimer);
        }
        mutationTimer = window.setTimeout(() => {
            mutationTimer = null;
            collectAndObserve();
        }, 120);
    }

    function init() {
        collectAndObserve();

        window.addEventListener('scroll', revealVisibleInViewport, { passive: true });
        window.addEventListener('load', revealVisibleInViewport, { once: true });

        if (document.body && typeof MutationObserver !== 'undefined') {
            const mo = new MutationObserver((mutations) => {
                for (const m of mutations) {
                    if (m.addedNodes && m.addedNodes.length > 0) {
                        scheduleRefresh();
                        break;
                    }
                }
            });
            mo.observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }

    window.__hhMaskReveal = {
        active: true,
        refresh: collectAndObserve,
    };
})();
