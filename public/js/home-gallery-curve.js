(() => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    function initCurveGallery() {
        const container = document.getElementById('photos');
        const workSection = document.getElementById('work');
        if (!(container instanceof HTMLElement) || !(workSection instanceof HTMLElement)) {
            return;
        }

        const originalItems = Array.from(container.querySelectorAll(':scope > .gallery-item'));
        if (originalItems.length < 3) {
            return;
        }

        // Build stage and duplicate items once so the curved panoramic strip loops seamlessly
        const stage = document.createElement('div');
        stage.className = 'hh-curve-stage';

        originalItems.forEach((item) => stage.appendChild(item));
        originalItems.forEach((item) => {
            const clone = item.cloneNode(true);
            if (clone instanceof HTMLElement) {
                clone.setAttribute('data-curve-clone', 'true');
                stage.appendChild(clone);
            }
        });

        const fadeLeft = document.createElement('div');
        fadeLeft.className = 'hh-curve-fade hh-curve-fade-left';
        fadeLeft.setAttribute('aria-hidden', 'true');

        const fadeRight = document.createElement('div');
        fadeRight.className = 'hh-curve-fade hh-curve-fade-right';
        fadeRight.setAttribute('aria-hidden', 'true');

        container.innerHTML = '';
        container.appendChild(stage);
        container.appendChild(fadeLeft);
        container.appendChild(fadeRight);
        container.classList.add('hh-curve-ready');

        // Add subtle botanical controls bar right below #photos
        const controls = document.createElement('div');
        controls.className = 'hh-curve-controls';
        controls.innerHTML =
            '<span class="hh-curve-hint">Drag to glide &middot; Hover to pause &middot; Click any photo to enlarge</span>' +
            '<div class="hh-curve-nav">' +
            '<button type="button" class="hh-curve-btn" data-curve-dir="-1" aria-label="Previous gallery photo"><i class="fas fa-arrow-left" aria-hidden="true"></i></button>' +
            '<button type="button" class="hh-curve-btn" data-curve-dir="1" aria-label="Next gallery photo"><i class="fas fa-arrow-right" aria-hidden="true"></i></button>' +
            '</div>';
        container.insertAdjacentElement('afterend', controls);

        const cards = Array.from(stage.querySelectorAll(':scope > .gallery-item'));

        let viewportW = container.clientWidth || window.innerWidth;
        let cardW = cards[0].offsetWidth || 320;
        let gap = Math.max(18, Math.round(cardW * 0.085));
        let stride = cardW + gap;
        let totalTrack = stride * cards.length;

        let scrollPos = 0;
        let velocity = 0;
        let autoSpeed = 0.52;
        let currentAuto = autoSpeed;
        let isHovering = false;
        let isDragging = false;
        let dragStartX = 0;
        let lastDragX = 0;
        let dragDistance = 0;
        let suppressNextClick = false;
        let isVisible = true;
        let rafId = null;
        let lastTime = 0;
        let lastWindowScrollY = window.scrollY || 0;

        function measure() {
            viewportW = container.clientWidth || window.innerWidth;
            cardW = cards[0].offsetWidth || 320;
            gap = Math.max(18, Math.round(cardW * 0.085));
            stride = cardW + gap;
            totalTrack = stride * cards.length;
        }

        function mod(n, m) {
            return ((n % m) + m) % m;
        }

        function layoutCards() {
            const halfW = viewportW / 2;
            const halfTrack = totalTrack / 2;
            const curveSpan = Math.max(360, viewportW * 0.54);

            for (let i = 0; i < cards.length; i++) {
                const card = cards[i];
                // Wrapped position centered around viewport middle
                const raw = mod(i * stride - scrollPos + halfTrack, totalTrack) - halfTrack;
                const centerX = halfW + raw;
                const norm = raw / curveSpan; // 0 at center, ~ +/-1 near edges
                const clamped = Math.max(-1.6, Math.min(1.6, norm));

                // Concave 3D panoramic arc (Annnimate-style curved cinema wall)
                const rotateY = -clamped * 34;
                const translateZ = clamped * clamped * 125 - 70;
                const translateY = clamped * clamped * -24;
                const scale = Math.max(0.84, 1.03 - Math.abs(clamped) * 0.08);
                const opacity = Math.max(0.2, 1 - Math.max(0, Math.abs(clamped) - 0.88) * 0.9);

                const x = centerX - cardW / 2;
                card.style.transform =
                    `translate3d(${x.toFixed(2)}px, calc(-50% + ${translateY.toFixed(2)}px), ${translateZ.toFixed(2)}px) ` +
                    `rotateY(${rotateY.toFixed(2)}deg) scale(${scale.toFixed(4)})`;
                card.style.opacity = opacity.toFixed(3);
            }
        }

        function tick(now) {
            if (!isVisible || document.hidden) {
                rafId = null;
                lastTime = 0;
                return;
            }

            if (!lastTime) {
                lastTime = now;
            }
            const dt = Math.min((now - lastTime) / 16.667, 2);
            lastTime = now;

            const targetAuto = (isHovering || isDragging) ? 0 : autoSpeed;
            currentAuto += (targetAuto - currentAuto) * Math.min(1, 0.08 * dt);

            if (!isDragging) {
                scrollPos += (currentAuto + velocity) * dt;
                velocity *= Math.pow(0.92, dt);
                if (Math.abs(velocity) < 0.01) {
                    velocity = 0;
                }
            }

            layoutCards();
            rafId = window.requestAnimationFrame(tick);
        }

        function start() {
            if (rafId === null && isVisible && !document.hidden) {
                lastTime = 0;
                rafId = window.requestAnimationFrame(tick);
            }
        }

        function stop() {
            if (rafId !== null) {
                window.cancelAnimationFrame(rafId);
                rafId = null;
                lastTime = 0;
            }
        }

        // Hover pause
        container.addEventListener('mouseenter', () => { isHovering = true; }, { passive: true });
        container.addEventListener('mouseleave', () => { isHovering = false; }, { passive: true });

        // Pointer drag with momentum
        container.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 && e.pointerType === 'mouse') return;
            isDragging = true;
            dragStartX = e.clientX;
            lastDragX = e.clientX;
            dragDistance = 0;
            velocity = 0;
            container.classList.add('is-dragging');
        });

        window.addEventListener('pointermove', (e) => {
            if (!isDragging) return;
            const dx = e.clientX - lastDragX;
            lastDragX = e.clientX;
            dragDistance += Math.abs(dx);
            scrollPos -= dx * 1.15;
            velocity = -dx * 0.42;
            layoutCards();
        }, { passive: true });

        function endDrag() {
            if (!isDragging) return;
            isDragging = false;
            container.classList.remove('is-dragging');
            if (dragDistance > 8) {
                suppressNextClick = true;
                window.setTimeout(() => { suppressNextClick = false; }, 120);
            }
        }

        window.addEventListener('pointerup', endDrag, { passive: true });
        window.addEventListener('pointercancel', endDrag, { passive: true });

        // Prevent accidental lightbox open right after dragging
        container.addEventListener('click', (e) => {
            if (suppressNextClick) {
                e.preventDefault();
                e.stopPropagation();
            }
        }, true);

        // Prev / Next buttons
        controls.addEventListener('click', (e) => {
            const btn = e.target instanceof Element ? e.target.closest('.hh-curve-btn') : null;
            if (!btn) return;
            const dir = Number(btn.getAttribute('data-curve-dir') || 1);
            velocity += dir * 24;
            start();
        });

        // Subtle scroll-velocity momentum boost as user scrolls past gallery
        window.addEventListener('scroll', () => {
            const y = window.scrollY || 0;
            const delta = y - lastWindowScrollY;
            lastWindowScrollY = y;
            if (isVisible && !isDragging && Math.abs(delta) > 0.5) {
                velocity = Math.max(-18, Math.min(18, velocity + delta * 0.08));
            }
        }, { passive: true });

        let resizeTimer = null;
        window.addEventListener('resize', () => {
            if (resizeTimer !== null) window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(() => {
                resizeTimer = null;
                measure();
                layoutCards();
            }, 120);
        }, { passive: true });

        if (typeof IntersectionObserver !== 'undefined') {
            const io = new IntersectionObserver(
                (entries) => {
                    isVisible = Boolean(entries[0]?.isIntersecting);
                    if (isVisible) {
                        start();
                    } else {
                        stop();
                    }
                },
                { threshold: 0.01 }
            );
            io.observe(container);
        }

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stop();
            } else {
                start();
            }
        });

        measure();
        layoutCards();
        start();

        window.__hhGalleryCurve = {
            active: true,
            count: cards.length,
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCurveGallery, { once: true });
    } else {
        initCurveGallery();
    }
})();
