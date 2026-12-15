(() => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const curtain = document.getElementById('hh-page-transition');
    if (!curtain) {
        return;
    }

    let isNavigating = false;
    let isDismissed = false;
    let touchStartY = null;

    function setLenisPaused(paused) {
        const lenis = window.__hhSmoothScroll && window.__hhSmoothScroll.instance;
        if (!lenis) return;
        if (paused && typeof lenis.stop === 'function') {
            lenis.stop();
        } else if (!paused && typeof lenis.start === 'function') {
            lenis.start();
        }
    }

    function dismissEntrance() {
        if (isDismissed) {
            return;
        }
        isDismissed = true;
        isNavigating = false;
        curtain.classList.remove('is-leaving', 'is-entering');

        window.removeEventListener('wheel', onFirstWheel, { capture: true });
        window.removeEventListener('touchstart', onTouchStart, { passive: true });
        window.removeEventListener('touchmove', onFirstTouchMove, { capture: true });
        window.removeEventListener('scroll', onFirstScroll);
        window.removeEventListener('keydown', onFirstKey);
        curtain.removeEventListener('click', onCurtainClick);

        window.setTimeout(() => {
            setLenisPaused(false);
        }, 120);
    }

    function onFirstWheel(event) {
        if (isDismissed) return;
        if (Math.abs(event.deltaY) < 2) return;
        event.preventDefault();
        event.stopPropagation();
        dismissEntrance();
    }

    function onTouchStart(event) {
        if (event.touches.length === 1) {
            touchStartY = event.touches[0].clientY;
        }
    }

    function onFirstTouchMove(event) {
        if (isDismissed || touchStartY === null || event.touches.length !== 1) return;
        if (Math.abs(event.touches[0].clientY - touchStartY) > 10) {
            event.preventDefault();
            event.stopPropagation();
            dismissEntrance();
        }
    }

    function onFirstScroll() {
        if (window.scrollY > 2) {
            dismissEntrance();
        }
    }

    function onFirstKey(event) {
        if (isDismissed) return;
        if (event.key === 'ArrowDown' || event.key === 'PageDown' || event.key === ' ' || event.key === 'Enter' || event.key === 'Escape') {
            event.preventDefault();
            dismissEntrance();
        }
    }

    function onCurtainClick() {
        dismissEntrance();
    }

    function armFirstScrollReveal() {
        isNavigating = false;
        // If user already loaded at a hash or scrolled position, dismiss immediately
        if (window.scrollY > 10 || (window.location.hash && window.location.hash.length > 1)) {
            dismissEntrance();
            return;
        }

        curtain.classList.remove('is-leaving');
        curtain.classList.add('is-entering');
        setLenisPaused(true);

        window.addEventListener('wheel', onFirstWheel, { passive: false, capture: true });
        window.addEventListener('touchstart', onTouchStart, { passive: true });
        window.addEventListener('touchmove', onFirstTouchMove, { passive: false, capture: true });
        window.addEventListener('scroll', onFirstScroll, { passive: true });
        window.addEventListener('keydown', onFirstKey);
        curtain.addEventListener('click', onCurtainClick);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', armFirstScrollReveal, { once: true });
    } else {
        armFirstScrollReveal();
    }

    // Reset curtain if restored from bfcache (browser Back/Forward)
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            isNavigating = false;
            isDismissed = true;
            curtain.classList.remove('is-leaving', 'is-entering');
            setLenisPaused(false);
        }
    });

    // Intercept internal navigation links for exit curtain transition + smooth section anchor settle
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link) {
            return;
        }

        const rawHref = (link.getAttribute('href') || '').trim();
        if (!rawHref || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) {
            return;
        }

        if (link.target && link.target !== '_self') {
            return;
        }

        if (link.hasAttribute('download')) {
            return;
        }

        // Same-page hash section transition
        if (rawHref.startsWith('#')) {
            const targetEl = rawHref.length > 1 ? document.querySelector(rawHref) : null;
            if (targetEl) {
                targetEl.classList.remove('hh-section-focus');
                void targetEl.offsetWidth;
                targetEl.classList.add('hh-section-focus');
                window.setTimeout(() => targetEl.classList.remove('hh-section-focus'), 680);
            }
            return;
        }

        let url;
        try {
            url = new URL(link.href, window.location.origin);
        } catch (_) {
            return;
        }

        if (url.origin !== window.location.origin) {
            return;
        }

        if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
            return;
        }

        if (isNavigating) {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        isNavigating = true;
        curtain.classList.remove('is-entering');
        curtain.classList.add('is-leaving');

        window.setTimeout(() => {
            window.location.href = url.href;
        }, 360);
    });

    window.__hhHomeTransition = { active: true };
})();
