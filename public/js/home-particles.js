(() => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const stage = document.getElementById('iowrms-particle-stage');
    const canvas = document.getElementById('hh-home-particles');
    if (!(stage instanceof HTMLElement) || !(canvas instanceof HTMLCanvasElement)) {
        return;
    }

    const ctx = canvas.getContext('2d', { alpha: true });
    if (!ctx) {
        return;
    }

    const stageTop = stage.querySelector('.iowrms-stage-top');
    const stageBottom = stage.querySelector('.iowrms-stage-bottom');

    // Exact IOWRMS .care-home palette on warm ivory (#fafbf5): deep forest ink + primary emerald + warm gold
    const SHADES = [
        [24, 49, 35],   // 0: #183123 deepest forest ink (primary core for IOWRMS)
        [37, 67, 49],   // 1: #254331 --dark IOWRMS forest green
        [48, 96, 68],   // 2: #306044 --primary IOWRMS emerald green
        [82, 134, 98],  // 3: #528662 soft botanical sage
        [181, 138, 64], // 4: #b58a40 IOWRMS warm gold accent
    ];

    const FOV = 560;
    const BASE_EASE = 0.052;
    const FRICTION = 0.885;
    const POINTER_RADIUS = 132;
    const SPRITE_SIZE = 32;

    // Pre-render crisp botanical ink sprites (solid crisp dot + clean anti-aliased edge for light canvas)
    const sprites = SHADES.map(([r, g, b]) => {
        const sc = document.createElement('canvas');
        sc.width = SPRITE_SIZE;
        sc.height = SPRITE_SIZE;
        const sctx = sc.getContext('2d');
        if (sctx) {
            const half = SPRITE_SIZE / 2;
            const grad = sctx.createRadialGradient(half, half, 0, half, half, half);
            grad.addColorStop(0, `rgba(${r}, ${g}, ${b}, 1)`);
            grad.addColorStop(0.56, `rgba(${r}, ${g}, ${b}, 0.96)`);
            grad.addColorStop(0.78, `rgba(${r}, ${g}, ${b}, 0.16)`);
            grad.addColorStop(1, `rgba(${r}, ${g}, ${b}, 0)`);
            sctx.fillStyle = grad;
            sctx.fillRect(0, 0, SPRITE_SIZE, SPRITE_SIZE);
        }
        return sc;
    });

    let width = 0;
    let height = 0;
    let dpr = 1;
    let particles = [];
    let ambientDust = [];
    let ripples = [];
    let rafId = null;
    let isVisible = true;
    let targetScroll = 0;
    let smoothScroll = 0;
    let rotX = 0;
    let rotY = 0;
    let targetRotX = 0;
    let targetRotY = 0;
    let pointer = { x: 0, y: 0, sx: 0, sy: 0, active: false, glow: 0 };
    let time = 0;
    let lastFrameTime = 0;

    function buildParticles() {
        const rect = stage.getBoundingClientRect();
        width = Math.max(300, Math.round(rect.width));
        height = Math.max(260, Math.round(rect.height));
        dpr = Math.min(window.devicePixelRatio || 1, 2);

        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        canvas.style.width = `${width}px`;
        canvas.style.height = `${height}px`;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const off = document.createElement('canvas');
        off.width = width;
        off.height = height;
        const octx = off.getContext('2d', { willReadFrequently: true });
        if (!octx) {
            return;
        }

        const measureSpacedLine = (text, weight, size, gapRatio) => {
            const chars = text.split('');
            octx.font = `${weight} ${size}px Manrope, "DM Sans", "Segoe UI", system-ui, sans-serif`;
            const gap = size * gapRatio;
            let totalW = 0;
            for (let i = 0; i < chars.length; i++) {
                totalW += octx.measureText(chars[i]).width;
                if (i < chars.length - 1) totalW += gap;
            }
            return totalW;
        };

        const sampleSpacedLine = (text, weight, size, gapRatio, centerY, targetStep, maxPts, isTopLine) => {
            octx.clearRect(0, 0, width, height);
            const chars = text.split('');
            octx.font = `${weight} ${size}px Manrope, "DM Sans", "Segoe UI", system-ui, sans-serif`;
            const gap = size * gapRatio;
            let totalW = 0;
            for (let i = 0; i < chars.length; i++) {
                totalW += octx.measureText(chars[i]).width;
                if (i < chars.length - 1) totalW += gap;
            }
            let cursorX = (width - totalW) / 2;
            octx.textAlign = 'left';
            octx.textBaseline = 'middle';
            octx.fillStyle = '#ffffff';
            for (let i = 0; i < chars.length; i++) {
                const ch = chars[i];
                octx.fillText(ch, cursorX, centerY);
                cursorX += octx.measureText(ch).width + gap;
            }

            const data = octx.getImageData(0, 0, width, height).data;
            let s = targetStep;
            const scan = (stepSize) => {
                const pts = [];
                for (let y = 0; y < height; y += stepSize) {
                    for (let x = 0; x < width; x += stepSize) {
                        if (data[(y * width + x) * 4 + 3] > 165) {
                            pts.push([x - width / 2, y - height / 2, isTopLine]);
                        }
                    }
                }
                return pts;
            };
            let pts = scan(s);
            while (pts.length > maxPts && s < 8) {
                s++;
                pts = scan(s);
            }
            return pts;
        };

        const maxTextWidth = width * 0.82;

        // Eyebrow line: "WELCOME TO"
        let topSize = Math.round(Math.min(width * 0.068, height * 0.115));
        const topGapRatio = 0.28;
        const topMeasured = measureSpacedLine('WELCOME TO', 600, topSize, topGapRatio);
        if (topMeasured > maxTextWidth && topMeasured > 0) {
            topSize = Math.floor(topSize * (maxTextWidth / topMeasured));
        }

        // Hero wordmark: "IOWRMS"
        let mainSize = Math.round(Math.min(width * 0.195, height * 0.33));
        const mainGapRatio = 0.23;
        const mainMeasured = measureSpacedLine('IOWRMS', 800, mainSize, mainGapRatio);
        if (mainMeasured > maxTextWidth && mainMeasured > 0) {
            mainSize = Math.floor(mainSize * (maxTextWidth / mainMeasured));
        }

        const lineSpacing = Math.round(mainSize * 0.72);
        const topY = height / 2 - lineSpacing * 0.72;
        const mainY = height / 2 + lineSpacing * 0.36;

        const topPts = sampleSpacedLine('WELCOME TO', 600, topSize, topGapRatio, topY, 2, 1900, true);
        const mainPts = sampleSpacedLine('IOWRMS', 800, mainSize, mainGapRatio, mainY, 3, 2900, false);
        const sampled = topPts.concat(mainPts);

        const spread = Math.max(width, height) * 0.52;
        particles = sampled.map(([tx, ty, isTop], index) => {
            // Organic botanical golden-angle spiral bloom entrance
            const goldenAngle = index * 2.399963229728653;
            const norm = (index % 360) / 360;
            const dist = 80 + Math.sqrt(norm) * spread * (0.65 + Math.random() * 0.45);
            const tz = (Math.random() - 0.5) * (isTop ? 10 : 18);

            const shadeRoll = Math.random();
            let spriteIdx;
            if (isTop) {
                spriteIdx = shadeRoll < 0.65 ? 2 : shadeRoll < 0.9 ? 1 : 3;
            } else {
                spriteIdx = shadeRoll < 0.56 ? 0 : shadeRoll < 0.8 ? 1 : shadeRoll < 0.92 ? 2 : 4;
            }

            return {
                x: Math.cos(goldenAngle) * dist,
                y: Math.sin(goldenAngle) * dist,
                z: (Math.random() - 0.5) * 260,
                tx,
                ty,
                tz,
                vx: 0,
                vy: 0,
                vz: 0,
                easeFactor: 0.82 + Math.random() * 0.38,
                size: isTop ? (1.4 + Math.random() * 0.5) : (1.85 + Math.random() * 0.85),
                alpha: isTop ? (0.86 + Math.random() * 0.14) : (0.9 + Math.random() * 0.1),
                phase: Math.random() * Math.PI * 2,
                driftAmp: isTop ? (0.18 + Math.random() * 0.24) : (0.3 + Math.random() * 0.42),
                disperseX: (Math.random() - 0.5) * 240,
                disperseY: -60 - Math.random() * 180,
                disperseZ: (Math.random() - 0.5) * 220,
                sprite: sprites[spriteIdx],
            };
        });

        const dustCount = width < 640 ? 75 : 160;
        ambientDust = Array.from({ length: dustCount }, () => {
            const roll = Math.random();
            const dustIdx = roll < 0.55 ? 3 : roll < 0.85 ? 2 : 4;
            return {
                x: (Math.random() - 0.5) * width * 1.15,
                y: (Math.random() - 0.5) * height * 1.15,
                z: (Math.random() - 0.5) * 240,
                vx: (Math.random() - 0.5) * 0.16,
                vy: -0.06 - Math.random() * 0.16,
                size: 1.6 + Math.random() * 2.0,
                alpha: 0.1 + Math.random() * 0.18,
                phase: Math.random() * Math.PI * 2,
                sprite: sprites[dustIdx],
            };
        });
    }

    function updateScrollTarget() {
        const rect = stage.getBoundingClientRect();
        if (rect.top >= 0) {
            targetScroll = 0;
        } else {
            targetScroll = Math.min(1, Math.abs(rect.top) / Math.max(240, rect.height * 0.82));
        }

        const hudOpacity = String(Math.max(0, 1 - targetScroll * 2.1).toFixed(3));
        if (stageTop instanceof HTMLElement) {
            stageTop.style.opacity = hudOpacity;
        }
        if (stageBottom instanceof HTMLElement) {
            stageBottom.style.opacity = hudOpacity;
        }
    }

    function spawnRipple(x, y) {
        if (ripples.length >= 4) {
            ripples.shift();
        }
        ripples.push({
            x,
            y,
            radius: 12,
            maxRadius: Math.min(420, Math.max(width, height) * 0.42),
            alpha: 0.55,
        });
    }

    function tick(now) {
        if (!isVisible || document.hidden) {
            rafId = null;
            lastFrameTime = 0;
            return;
        }

        if (!lastFrameTime) {
            lastFrameTime = now;
        }
        const dt = Math.min((now - lastFrameTime) / 16.667, 2);
        lastFrameTime = now;

        time += 0.016 * dt;
        smoothScroll += (targetScroll - smoothScroll) * Math.min(1, 0.09 * dt);

        if (pointer.active) {
            pointer.sx += (pointer.x - pointer.sx) * Math.min(1, 0.2 * dt);
            pointer.sy += (pointer.y - pointer.sy) * Math.min(1, 0.2 * dt);
            pointer.glow += (1 - pointer.glow) * Math.min(1, 0.12 * dt);
        } else {
            pointer.glow += (0 - pointer.glow) * Math.min(1, 0.08 * dt);
            targetRotY = Math.sin(time * 0.38) * 0.075;
            targetRotX = Math.cos(time * 0.3) * 0.036;
        }

        const rotLerp = Math.min(1, 0.05 * dt);
        rotX += (targetRotX - rotX) * rotLerp;
        rotY += (targetRotY - rotY) * rotLerp;

        const cosY = Math.cos(rotY);
        const sinY = Math.sin(rotY);
        const cosX = Math.cos(rotX);
        const sinX = Math.sin(rotX);

        ctx.clearRect(0, 0, width, height);

        const cx = width / 2;
        const cy = height / 2;

        // Soft botanical spotlight following cursor
        if (pointer.glow > 0.01) {
            const auraRadius = POINTER_RADIUS * 1.9;
            const aura = ctx.createRadialGradient(
                pointer.sx,
                pointer.sy,
                0,
                pointer.sx,
                pointer.sy,
                auraRadius
            );
            aura.addColorStop(0, `rgba(48, 96, 68, ${(0.075 * pointer.glow).toFixed(4)})`);
            aura.addColorStop(0.45, `rgba(181, 138, 64, ${(0.03 * pointer.glow).toFixed(4)})`);
            aura.addColorStop(1, 'rgba(48, 96, 68, 0)');
            ctx.fillStyle = aura;
            ctx.fillRect(
                pointer.sx - auraRadius,
                pointer.sy - auraRadius,
                auraRadius * 2,
                auraRadius * 2
            );
        }

        // Update and draw expanding click ripples
        for (let r = ripples.length - 1; r >= 0; r--) {
            const rip = ripples[r];
            rip.radius += (8.5 + (rip.maxRadius - rip.radius) * 0.035) * dt;
            rip.alpha *= Math.pow(0.945, dt);
            if (rip.radius >= rip.maxRadius || rip.alpha < 0.015) {
                ripples.splice(r, 1);
                continue;
            }
            ctx.save();
            ctx.beginPath();
            ctx.arc(rip.x, rip.y, rip.radius, 0, Math.PI * 2);
            ctx.strokeStyle = `rgba(48, 96, 68, ${(rip.alpha * 0.48).toFixed(3)})`;
            ctx.lineWidth = 1.25;
            ctx.stroke();

            if (rip.radius > 24) {
                ctx.beginPath();
                ctx.arc(rip.x, rip.y, rip.radius * 0.72, 0, Math.PI * 2);
                ctx.strokeStyle = `rgba(181, 138, 64, ${(rip.alpha * 0.36).toFixed(3)})`;
                ctx.lineWidth = 0.9;
                ctx.stroke();
            }
            ctx.restore();
        }

        // Ambient floating botanical motes
        for (let i = 0; i < ambientDust.length; i++) {
            const d = ambientDust[i];
            d.x += d.vx * dt;
            d.y += d.vy * dt;
            d.phase += 0.015 * dt;
            if (d.y < -height * 0.58) {
                d.y = height * 0.58;
                d.x = (Math.random() - 0.5) * width * 1.15;
            }
            const scale = FOV / (FOV + d.z + 180);
            if (scale <= 0) continue;
            const sx = cx + d.x * scale;
            const sy = cy + d.y * scale;
            const drawSize = d.size * scale;
            ctx.globalAlpha = d.alpha * (0.68 + 0.32 * Math.sin(d.phase)) * (1 - smoothScroll * 0.55);
            ctx.drawImage(d.sprite, sx - drawSize, sy - drawSize, drawSize * 2, drawSize * 2);
        }

        const frictionStep = Math.pow(FRICTION, dt);
        const hasRipples = ripples.length > 0;
        const nearCursor = [];

        for (let i = 0; i < particles.length; i++) {
            const p = particles[i];

            const breathX = Math.sin(time + p.phase) * p.driftAmp;
            const breathY = Math.cos(time * 0.9 + p.phase) * p.driftAmp;
            const goalX = p.tx + breathX + p.disperseX * smoothScroll;
            const goalY = p.ty + breathY + p.disperseY * smoothScroll;
            const goalZ = p.tz + p.disperseZ * smoothScroll;

            const easeStep = BASE_EASE * p.easeFactor * dt;
            p.vx += (goalX - p.x) * easeStep;
            p.vy += (goalY - p.y) * easeStep;
            p.vz += (goalZ - p.z) * easeStep;

            const rx = p.x * cosY - p.z * sinY;
            const rz1 = p.x * sinY + p.z * cosY;
            const ry = p.y * cosX - rz1 * sinX;
            const rz = p.y * sinX + rz1 * cosX;

            const scale = FOV / Math.max(60, FOV + rz + 120);
            const sx = cx + rx * scale;
            const sy = cy + ry * scale;

            if (pointer.active) {
                const dx = sx - pointer.sx;
                const dy = sy - pointer.sy;
                const dist = Math.hypot(dx, dy);
                if (dist > 0.5 && dist < POINTER_RADIUS) {
                    const falloff = (POINTER_RADIUS - dist) / POINTER_RADIUS;
                    const force = falloff * falloff * 3.4 * dt;
                    p.vx += (dx / dist) * force;
                    p.vy += (dy / dist) * force;
                    p.vz += Math.sin(p.phase) * force * 0.8;

                    if (nearCursor.length < 24 && (i & 3) === 0) {
                        nearCursor.push(sx, sy);
                    }
                }
            }

            if (hasRipples) {
                for (let r = 0; r < ripples.length; r++) {
                    const rip = ripples[r];
                    const dx = sx - rip.x;
                    const dy = sy - rip.y;
                    const dist = Math.hypot(dx, dy);
                    const ringDelta = Math.abs(dist - rip.radius);
                    if (dist > 1 && ringDelta < 46) {
                        const wave = (1 - ringDelta / 46) * rip.alpha * 6.8 * dt;
                        p.vx += (dx / dist) * wave;
                        p.vy += (dy / dist) * wave;
                        p.vz += Math.cos(p.phase) * wave * 0.9;
                    }
                }
            }

            p.vx *= frictionStep;
            p.vy *= frictionStep;
            p.vz *= frictionStep;

            p.x += p.vx * dt;
            p.y += p.vy * dt;
            p.z += p.vz * dt;

            const depthAlpha = Math.max(0.2, Math.min(1, p.alpha * scale * (1 - smoothScroll * 0.52)));
            const drawSize = Math.max(1.5, p.size * scale);

            ctx.globalAlpha = depthAlpha;
            ctx.drawImage(p.sprite, sx - drawSize, sy - drawSize, drawSize * 2, drawSize * 2);
        }

        // Subtle gossamer constellation filaments between disturbed particles near cursor
        if (nearCursor.length >= 4) {
            ctx.save();
            ctx.lineWidth = 0.65;
            ctx.strokeStyle = 'rgba(48, 96, 68, 0.16)';
            ctx.beginPath();
            for (let a = 0; a < nearCursor.length; a += 2) {
                const ax = nearCursor[a];
                const ay = nearCursor[a + 1];
                for (let b = a + 2; b < nearCursor.length; b += 2) {
                    const bx = nearCursor[b];
                    const by = nearCursor[b + 1];
                    const d2 = (ax - bx) * (ax - bx) + (ay - by) * (ay - by);
                    if (d2 < 3025) {
                        ctx.moveTo(ax, ay);
                        ctx.lineTo(bx, by);
                    }
                }
            }
            ctx.stroke();
            ctx.restore();
        }

        ctx.globalAlpha = 1;
        rafId = window.requestAnimationFrame(tick);
    }

    function start() {
        if (rafId === null && isVisible && !document.hidden) {
            lastFrameTime = 0;
            rafId = window.requestAnimationFrame(tick);
        }
    }

    function stop() {
        if (rafId !== null) {
            window.cancelAnimationFrame(rafId);
            rafId = null;
            lastFrameTime = 0;
        }
    }

    function updatePointer(clientX, clientY) {
        const rect = stage.getBoundingClientRect();
        const nextX = clientX - rect.left;
        const nextY = clientY - rect.top;
        if (!pointer.active) {
            pointer.sx = nextX;
            pointer.sy = nextY;
        }
        pointer.x = nextX;
        pointer.y = nextY;
        pointer.active = true;

        const nx = (nextX / Math.max(1, rect.width) - 0.5) * 2;
        const ny = (nextY / Math.max(1, rect.height) - 0.5) * 2;
        targetRotY = nx * 0.18;
        targetRotX = -ny * 0.11;
    }

    stage.addEventListener('mousemove', (e) => updatePointer(e.clientX, e.clientY), { passive: true });
    stage.addEventListener('mouseleave', () => { pointer.active = false; }, { passive: true });
    stage.addEventListener('click', (e) => {
        if (e.target instanceof Element && e.target.closest('a, button')) {
            return;
        }
        updatePointer(e.clientX, e.clientY);
        spawnRipple(pointer.x, pointer.y);
    }, { passive: true });

    stage.addEventListener('touchstart', (e) => {
        if (e.touches.length === 1) {
            updatePointer(e.touches[0].clientX, e.touches[0].clientY);
            spawnRipple(pointer.x, pointer.y);
        }
    }, { passive: true });
    stage.addEventListener('touchmove', (e) => {
        if (e.touches.length === 1) {
            updatePointer(e.touches[0].clientX, e.touches[0].clientY);
        }
    }, { passive: true });
    stage.addEventListener('touchend', () => { pointer.active = false; }, { passive: true });

    window.addEventListener('scroll', updateScrollTarget, { passive: true });

    let resizeTimer = null;
    window.addEventListener('resize', () => {
        if (resizeTimer !== null) {
            window.clearTimeout(resizeTimer);
        }
        resizeTimer = window.setTimeout(() => {
            resizeTimer = null;
            buildParticles();
        }, 160);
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
        io.observe(stage);
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stop();
        } else {
            start();
        }
    });

    function initStage() {
        buildParticles();
        updateScrollTarget();
        start();
    }

    // Wait briefly for Manrope webfont so canvas glyph sampling is razor-sharp
    if (document.fonts && document.fonts.ready) {
        let settled = false;
        const launch = () => {
            if (settled) return;
            settled = true;
            initStage();
        };
        document.fonts.ready.then(launch).catch(launch);
        window.setTimeout(launch, 350);
    } else {
        initStage();
    }

    window.__hhHomeParticles = {
        active: true,
        text: 'WELCOME TO IOWRMS',
        theme: 'iowrms-botanical-ivory',
        count: () => particles.length,
    };
})();
