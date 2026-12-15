(() => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const progressBar = document.getElementById('hh-scroll-progress-bar');
    const heroImage = document.getElementById('rightImage');
    const parallaxTargets = Array.from(document.querySelectorAll('#top_part, #events, #programs, #work, #bio, #contact'));

    let smoothVelocity = 0;
    let lenisInstance = null;

    function updateProgressAndParallax(scrollY, velocity) {
        const doc = document.documentElement;
        const maxScroll = Math.max(1, doc.scrollHeight - window.innerHeight);
        const progress = Math.max(0, Math.min(1, scrollY / maxScroll));

        if (progressBar) {
            progressBar.style.transform = `scaleX(${progress.toFixed(4)})`;
        }

        // Smooth velocity damping for subtle kinetic feel
        smoothVelocity += (velocity - smoothVelocity) * 0.14;

        // Gentle vertical parallax on the hero photo
        if (heroImage) {
            const rect = heroImage.getBoundingClientRect();
            const vh = window.innerHeight || 800;
            if (rect.bottom > 0 && rect.top < vh) {
                const centerProgress = (rect.top + rect.height / 2 - vh / 2) / vh;
                const shiftY = Math.max(-18, Math.min(18, centerProgress * -22));
                heroImage.style.backgroundPosition = `center calc(50% + ${shiftY.toFixed(1)}px)`;
            }
        }
    }

    function bindAnchorSmoothScroll(scrollToFn) {
        document.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href^="#"]') : null;
            if (!link) return;
            const href = (link.getAttribute('href') || '').trim();
            if (href.length <= 1) return;
            const target = document.querySelector(href);
            if (!target) return;

            event.preventDefault();
            scrollToFn(target);
        });
    }

    function initLenis() {
        if (typeof window.Lenis !== 'function') {
            return false;
        }

        lenisInstance = new window.Lenis({
            lerp: 0.1,
            smoothWheel: true,
            wheelMultiplier: 1.0,
            touchMultiplier: 1.4,
            autoResize: true,
            prevent: (node) => {
                if (!(node instanceof Element)) return false;
                if (node === document.body || node === document.documentElement) return false;
                return Boolean(
                    node.closest('#magnify.is-open, .modal.show, .modal-overlay.active, iframe, textarea, select, [data-lenis-prevent]')
                );
            },
        });

        lenisInstance.on('scroll', (e) => {
            updateProgressAndParallax(e.scroll, e.velocity || 0);
        });

        window.addEventListener('load', () => {
            if (lenisInstance && typeof lenisInstance.resize === 'function') {
                lenisInstance.resize();
            }
        }, { once: true });

        function raf(time) {
            lenisInstance.raf(time);
            window.requestAnimationFrame(raf);
        }
        window.requestAnimationFrame(raf);

        bindAnchorSmoothScroll((target) => {
            lenisInstance.scrollTo(target, { offset: -86, duration: 1.25 });
        });

        window.__hhSmoothScroll = { engine: 'lenis', instance: lenisInstance };
        return true;
    }

    // Zero-dependency inertia fallback if CDN is offline
    function initFallbackSmoothScroll() {
        let targetY = window.scrollY || 0;
        let currentY = targetY;
        let rafId = null;
        let lastY = currentY;

        function isPrevented(el) {
            if (!(el instanceof Element)) return false;
            return Boolean(
                el.closest('#magnify.is-open, .modal.show, .modal-overlay.active, iframe, textarea, select, [data-lenis-prevent]')
            );
        }

        function step() {
            const diff = targetY - currentY;
            currentY += diff * 0.095;
            const velocity = currentY - lastY;
            lastY = currentY;

            window.scrollTo(0, currentY);
            updateProgressAndParallax(currentY, velocity);

            if (Math.abs(diff) > 0.35) {
                rafId = window.requestAnimationFrame(step);
            } else {
                currentY = targetY;
                window.scrollTo(0, currentY);
                updateProgressAndParallax(currentY, 0);
                rafId = null;
            }
        }

        window.addEventListener(
            'wheel',
            (e) => {
                if (e.ctrlKey || isPrevented(e.target)) return;
                const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                const next = Math.max(0, Math.min(maxScroll, targetY + e.deltaY * 0.95));
                // Let rubber-band.js handle overscroll past top/bottom edge
                if ((targetY <= 0 && e.deltaY < 0) || (targetY >= maxScroll && e.deltaY > 0)) {
                    return;
                }
                e.preventDefault();
                targetY = next;
                if (rafId === null) {
                    currentY = window.scrollY || currentY;
                    lastY = currentY;
                    rafId = window.requestAnimationFrame(step);
                }
            },
            { passive: false }
        );

        window.addEventListener('scroll', () => {
            if (rafId === null) {
                currentY = window.scrollY || 0;
                targetY = currentY;
                updateProgressAndParallax(currentY, 0);
            }
        }, { passive: true });

        bindAnchorSmoothScroll((target) => {
            const rect = target.getBoundingClientRect();
            const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
            targetY = Math.max(0, Math.min(maxScroll, (window.scrollY || 0) + rect.top - 86));
            if (rafId === null) {
                currentY = window.scrollY || 0;
                lastY = currentY;
                rafId = window.requestAnimationFrame(step);
            }
        });

        window.__hhSmoothScroll = { engine: 'fallback' };
    }

    function setupMapScrollGuard() {
        const mapCard = document.querySelector('#rightMap .malaysia-map-card');
        if (!(mapCard instanceof HTMLElement)) {
            return;
        }

        const mapFrame = mapCard.querySelector('#live_orphanage_map, #malaysia_places_map');
        if (mapFrame instanceof HTMLElement && mapFrame.parentElement === mapCard) {
            const shell = document.createElement('div');
            shell.className = 'hh-map-wrap-shell';
            mapCard.insertBefore(shell, mapFrame);
            shell.appendChild(mapFrame);

            const otherMap = mapCard.querySelector('#live_orphanage_map, #malaysia_places_map');
            if (otherMap instanceof HTMLElement && otherMap !== mapFrame && otherMap.parentElement === mapCard) {
                shell.appendChild(otherMap);
            }

            const pill = document.createElement('span');
            pill.className = 'hh-map-interact-pill';
            pill.innerHTML = '<i class="fas fa-hand-pointer" aria-hidden="true"></i> Click map to pan &amp; zoom';
            shell.appendChild(pill);

            shell.addEventListener('click', () => {
                mapCard.classList.add('hh-map-interactive');
            });
        }

        mapCard.addEventListener('mouseleave', () => {
            mapCard.classList.remove('hh-map-interactive');
        }, { passive: true });

        document.addEventListener('click', (event) => {
            if (event.target instanceof Node && !mapCard.contains(event.target)) {
                mapCard.classList.remove('hh-map-interactive');
            }
        });
    }

    function boot() {
        setupMapScrollGuard();
        if (!initLenis()) {
            initFallbackSmoothScroll();
        }
        updateProgressAndParallax(window.scrollY || 0, 0);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})();
