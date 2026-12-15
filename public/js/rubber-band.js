(() => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    if (document.body && document.body.getAttribute('data-page') === '/') {
        return;
    }

    const MAX_STRETCH = 76;
    const RESISTANCE = 150;
    const SPRING_STIFFNESS = 0.16;
    const SPRING_DAMPING = 0.72;
    const WHEEL_IDLE_MS = 85;

    let rawPull = 0;
    let currentOffset = 0;
    let velocity = 0;
    let rafId = null;
    let wheelTimer = null;
    let touchStartY = null;
    let isTouching = false;

    function rubberOffset(raw) {
        if (raw === 0) {
            return 0;
        }
        const sign = raw > 0 ? 1 : -1;
        const abs = Math.abs(raw);
        return sign * MAX_STRETCH * (1 - 1 / (1 + abs / RESISTANCE));
    }

    function hasOpenModal() {
        return Boolean(
            document.querySelector(
                '.modal-overlay.active, .modal.show, .modal-backdrop, [role="dialog"]:not([hidden]):not([aria-hidden="true"])'
            )
        );
    }

    function isNestedScrollable(target, deltaY) {
        if (!(target instanceof Element)) {
            return false;
        }

        const tag = target.tagName;
        if (tag === 'TEXTAREA' || tag === 'SELECT') {
            return true;
        }

        let el = target;
        const scroller = document.scrollingElement || document.documentElement;
        while (el && el !== document.body && el !== document.documentElement && el !== scroller) {
            const style = window.getComputedStyle(el);
            const overflowY = style.overflowY;
            if ((overflowY === 'auto' || overflowY === 'scroll') && el.scrollHeight > el.clientHeight + 1) {
                if (deltaY < 0 && el.scrollTop > 0) {
                    return true;
                }
                if (deltaY > 0 && el.scrollTop + el.clientHeight < el.scrollHeight - 1) {
                    return true;
                }
            }
            el = el.parentElement;
        }

        return false;
    }

    function getEdgeState() {
        const scroller = document.scrollingElement || document.documentElement;
        const scrollTop = scroller ? scroller.scrollTop : window.scrollY || 0;
        const clientHeight = scroller ? scroller.clientHeight : window.innerHeight;
        const scrollHeight = scroller ? scroller.scrollHeight : document.documentElement.scrollHeight;

        return {
            atTop: scrollTop <= 1,
            atBottom: scrollTop + clientHeight >= scrollHeight - 2,
        };
    }

    function applyTransform(offset) {
        const body = document.body;
        if (!body) {
            return;
        }

        if (Math.abs(offset) < 0.25 && rawPull === 0) {
            body.style.transform = '';
            body.classList.remove('hh-rubber-band-active');
            currentOffset = 0;
            velocity = 0;
            return;
        }

        body.classList.add('hh-rubber-band-active');
        body.style.transform = `translate3d(0, ${offset.toFixed(2)}px, 0)`;
    }

    function startSpringBack() {
        if (rafId !== null) {
            return;
        }

        rawPull = 0;

        const step = () => {
            const force = -SPRING_STIFFNESS * currentOffset;
            velocity = (velocity + force) * SPRING_DAMPING;
            currentOffset += velocity;

            if (Math.abs(currentOffset) < 0.35 && Math.abs(velocity) < 0.35) {
                rafId = null;
                applyTransform(0);
                return;
            }

            applyTransform(currentOffset);
            rafId = window.requestAnimationFrame(step);
        };

        rafId = window.requestAnimationFrame(step);
    }

    function cancelSpring() {
        if (rafId !== null) {
            window.cancelAnimationFrame(rafId);
            rafId = null;
        }
        velocity = 0;
    }

    window.addEventListener(
        'wheel',
        (e) => {
            if (e.ctrlKey || hasOpenModal() || isNestedScrollable(e.target, e.deltaY)) {
                return;
            }

            const { atTop, atBottom } = getEdgeState();
            const pullingTop = atTop && e.deltaY < 0;
            const pullingBottom = atBottom && e.deltaY > 0;

            // Immediately release rubber-band transform if user scrolls away from an edge
            if ((rawPull < 0 && e.deltaY < 0) || (rawPull > 0 && e.deltaY > 0)) {
                cancelSpring();
                if (wheelTimer !== null) {
                    window.clearTimeout(wheelTimer);
                    wheelTimer = null;
                }
                rawPull = 0;
                applyTransform(0);
                return;
            }

            if (!pullingTop && !pullingBottom && rawPull === 0) {
                return;
            }

            if ((pullingTop && rawPull >= 0) || (pullingBottom && rawPull <= 0) || rawPull !== 0) {
                cancelSpring();
                rawPull += -e.deltaY * 0.55;

                if (atTop && !atBottom && rawPull < 0) {
                    rawPull = 0;
                } else if (atBottom && !atTop && rawPull > 0) {
                    rawPull = 0;
                }

                currentOffset = rubberOffset(rawPull);
                applyTransform(currentOffset);

                if (wheelTimer !== null) {
                    window.clearTimeout(wheelTimer);
                }
                wheelTimer = window.setTimeout(() => {
                    wheelTimer = null;
                    startSpringBack();
                }, WHEEL_IDLE_MS);
            }
        },
        { passive: true }
    );

    window.addEventListener(
        'touchstart',
        (e) => {
            if (e.touches.length !== 1 || hasOpenModal()) {
                touchStartY = null;
                isTouching = false;
                return;
            }
            touchStartY = e.touches[0].clientY;
            isTouching = true;
            cancelSpring();
        },
        { passive: true }
    );

    window.addEventListener(
        'touchmove',
        (e) => {
            if (!isTouching || touchStartY === null || e.touches.length !== 1) {
                return;
            }

            const currentY = e.touches[0].clientY;
            const dy = currentY - touchStartY;
            touchStartY = currentY;

            if (isNestedScrollable(e.target, -dy)) {
                return;
            }

            const { atTop, atBottom } = getEdgeState();
            if ((atTop && dy > 0) || (atBottom && dy < 0) || rawPull !== 0) {
                rawPull += dy * 0.75;
                if (atTop && !atBottom && rawPull < 0) {
                    rawPull = 0;
                } else if (atBottom && !atTop && rawPull > 0) {
                    rawPull = 0;
                }
                currentOffset = rubberOffset(rawPull);
                applyTransform(currentOffset);
            }
        },
        { passive: true }
    );

    function endTouch() {
        if (!isTouching) {
            return;
        }
        isTouching = false;
        touchStartY = null;
        if (currentOffset !== 0 || rawPull !== 0) {
            startSpringBack();
        }
    }

    window.addEventListener('touchend', endTouch, { passive: true });
    window.addEventListener('touchcancel', endTouch, { passive: true });

    window.__hhRubberBand = { active: true };
})();
