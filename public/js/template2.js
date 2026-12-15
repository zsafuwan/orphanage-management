// Navigation header scroll behavior matching template 2
var width = $(window).width();

function updateHeaderOnScroll() {
    var width = $(window).width();
    if (width >= 1000) {
        if (document.body.scrollTop > 30 || document.documentElement.scrollTop > 30) {
            $("#header").css({
                "background": "rgba(255, 255, 255, 0.98)",
                "color": "#12141d",
                "box-shadow": "0px 4px 20px rgba(0,0,0,0.08)",
                "padding": "12px 4vw"
            });
        } else {
            $("#header").css({
                "background": "rgba(255, 255, 255, 0.95)",
                "color": "#12141d",
                "box-shadow": "0px 2px 14px rgba(0,0,0,0.05)",
                "padding": "14px 4vw"
            });
        }
        $("#header .logo-sub").css("color", "#64748b");
        $("#navigation a:not(.nav-cta-btn):not(.nav-portal-link)").css("color", "#1e293b");
        $(".nav-portal-link").css({
            "background": "rgba(18, 20, 29, 0.05)",
            "color": "#12141d",
            "border-color": "rgba(0, 0, 0, 0.1)"
        });
    } else {
        // Reset desktop inline overrides on phone/tablet widths so CSS takes full control
        $("#header").removeAttr("style");
        $("#header .logo-sub").removeAttr("style");
        $(".nav-portal-link").removeAttr("style");
    }
}

window.onscroll = updateHeaderOnScroll;
$(window).on("resize", updateHeaderOnScroll);

// Lightbox FLIP card magnify functions
var _magnifySourceEl = null;
var _magnifyCloseTimer = null;

function magnify(imglink, captionText, sourceEl) {
    if (_magnifyCloseTimer) {
        clearTimeout(_magnifyCloseTimer);
        _magnifyCloseTimer = null;
    }

    var overlay = document.getElementById("magnify");
    var card = document.getElementById("magnify_card");
    var imgBox = document.getElementById("img_here");
    var badgeEl = document.getElementById("magnify_badge");
    var captionEl = document.getElementById("magnify_caption");
    if (!overlay || !card || !imgBox) return;

    if (!sourceEl) {
        var galleryImgs = document.querySelectorAll(".gallery-item img");
        for (var i = 0; i < galleryImgs.length; i++) {
            if (galleryImgs[i].src === imglink || galleryImgs[i].getAttribute("src") === imglink) {
                sourceEl = galleryImgs[i];
                break;
            }
        }
    }
    _magnifySourceEl = sourceEl || null;

    var badgeText = "IOWRMS Activity";
    if (_magnifySourceEl && _magnifySourceEl.parentElement) {
        var siblingBadge = _magnifySourceEl.parentElement.querySelector(".gallery-badge");
        if (siblingBadge && siblingBadge.textContent.trim()) {
            badgeText = siblingBadge.textContent.trim();
        }
    }

    imgBox.src = imglink;
    imgBox.alt = captionText || "IOWRMS Activities";
    if (badgeEl) badgeEl.textContent = badgeText;
    if (captionEl) captionEl.textContent = captionText || "IOWRMS Activities";

    overlay.style.display = "flex";
    overlay.classList.remove("is-open");

    card.style.transition = "none";
    card.style.opacity = "0";
    card.style.transform = "translate3d(0, 24px, 0) scale(0.84)";

    if (_magnifySourceEl && typeof _magnifySourceEl.getBoundingClientRect === "function") {
        var firstRect = _magnifySourceEl.getBoundingClientRect();
        var lastRect = card.getBoundingClientRect();
        if (firstRect.width > 0 && lastRect.width > 0) {
            var dx = (firstRect.left + firstRect.width / 2) - (lastRect.left + lastRect.width / 2);
            var dy = (firstRect.top + firstRect.height / 2) - (lastRect.top + lastRect.height / 2);
            var sx = Math.max(0.25, Math.min(0.95, firstRect.width / lastRect.width));
            var sy = Math.max(0.25, Math.min(0.95, firstRect.height / lastRect.height));
            var s = Math.min(sx, sy);
            card.style.transform = "translate3d(" + dx.toFixed(1) + "px, " + dy.toFixed(1) + "px, 0) scale(" + s.toFixed(3) + ")";
        }
    }

    void card.offsetWidth;

    card.style.transition = "";
    overlay.classList.add("is-open");
    card.style.opacity = "1";
    card.style.transform = "translate3d(0, 0, 0) scale(1)";
}

function closemagnify() {
    var overlay = document.getElementById("magnify");
    var card = document.getElementById("magnify_card");
    var imgBox = document.getElementById("img_here");
    if (!overlay || !card) return;

    overlay.classList.remove("is-open");
    card.style.opacity = "0";

    var targetTransform = "translate3d(0, 20px, 0) scale(0.86)";
    if (_magnifySourceEl && typeof _magnifySourceEl.getBoundingClientRect === "function") {
        var firstRect = _magnifySourceEl.getBoundingClientRect();
        var lastRect = card.getBoundingClientRect();
        if (firstRect.width > 0 && lastRect.width > 0) {
            var dx = (firstRect.left + firstRect.width / 2) - (lastRect.left + lastRect.width / 2);
            var dy = (firstRect.top + firstRect.height / 2) - (lastRect.top + lastRect.height / 2);
            var s = Math.max(0.25, Math.min(0.95, Math.min(firstRect.width / lastRect.width, firstRect.height / lastRect.height)));
            targetTransform = "translate3d(" + dx.toFixed(1) + "px, " + dy.toFixed(1) + "px, 0) scale(" + s.toFixed(3) + ")";
        }
    }
    card.style.transform = targetTransform;

    _magnifyCloseTimer = setTimeout(function() {
        overlay.style.display = "none";
        card.style.transform = "";
        card.style.opacity = "";
        if (imgBox) {
            imgBox.removeAttribute("src");
            imgBox.alt = "";
        }
        _magnifyCloseTimer = null;
    }, 360);
}

(function initMagnifyCardTilt() {
    var card = document.getElementById("magnify_card");
    if (!card) return;
    card.addEventListener("mousemove", function(e) {
        if (!document.getElementById("magnify").classList.contains("is-open")) return;
        var rect = card.getBoundingClientRect();
        var nx = (e.clientX - rect.left) / Math.max(1, rect.width) - 0.5;
        var ny = (e.clientY - rect.top) / Math.max(1, rect.height) - 0.5;
        card.style.transition = "transform 0.14s ease-out";
        card.style.transform = "rotateY(" + (nx * 6).toFixed(2) + "deg) rotateX(" + (-ny * 6).toFixed(2) + "deg) scale(1.01)";
    });
    card.addEventListener("mouseleave", function() {
        if (!document.getElementById("magnify").classList.contains("is-open")) return;
        card.style.transition = "";
        card.style.transform = "translate3d(0, 0, 0) scale(1)";
    });
})();

// Toast notification helper
function showToast(message, isSuccess) {
    var toast = $("#toast_msg");
    toast.html((isSuccess ? '<i class="fas fa-check-circle" style="color:#22c55e;"></i> ' : '<i class="fas fa-exclamation-circle" style="color:#ef4444;"></i> ') + message);
    toast.css("display", "flex");
    toast.addClass("animated fadeInUp");
    setTimeout(function() {
        toast.removeClass("fadeInUp").addClass("fadeOutDown");
        setTimeout(function() {
            toast.css("display", "none").removeClass("fadeOutDown");
        }, 500);
    }, 4500);
}

// Preloader fadeout matching template 2
setTimeout(function() {
    $("#loading").addClass("animated fadeOut");
    setTimeout(function() {
        $("#loading").removeClass("animated fadeOut");
        $("#loading").css("display", "none");
    }, 600);
}, 1200);

// Smooth scrolling for anchor hash links
$(document).ready(function() {
    updateHeaderOnScroll();

    // Phone / mobile width navigation toggle
    $("#mobile_nav_toggle").on("click", function(e) {
        e.stopPropagation();
        var header = $("#header");
        var isOpen = header.hasClass("nav-open");
        
        if (isOpen) {
            header.removeClass("nav-open");
            $(this).find("i").removeClass("fa-times").addClass("fa-bars");
            $(this).attr("aria-expanded", "false");
        } else {
            header.addClass("nav-open");
            $(this).find("i").removeClass("fa-bars").addClass("fa-times");
            $(this).attr("aria-expanded", "true");
        }
    });

    // Auto-close mobile navigation when a menu link is tapped
    $("#navigation a").on("click", function() {
        if ($(window).width() <= 1000) {
            $("#header").removeClass("nav-open");
            $("#mobile_nav_toggle").find("i").removeClass("fa-times").addClass("fa-bars");
            $("#mobile_nav_toggle").attr("aria-expanded", "false");
        }
    });

    // Close mobile menu when tapping anywhere outside the header
    $(document).on("click", function(e) {
        if (!$(e.target).closest("#header").length && $("#header").hasClass("nav-open")) {
            $("#header").removeClass("nav-open");
            $("#mobile_nav_toggle").find("i").removeClass("fa-times").addClass("fa-bars");
            $("#mobile_nav_toggle").attr("aria-expanded", "false");
        }
    });

    $("a").on("click", function(event) {
        if (this.hash !== "" && $(this.hash).length) {
            event.preventDefault();
            var hash = this.hash;
            var targetOffset = $(hash).offset().top - 70;
            $("body,html").animate({
                scrollTop: targetOffset
            }, 900, function() {
                window.location.hash = hash;
            });
        }
    });

    // Close modal on escape key
    $(document).keyup(function(e) {
        if (e.key === "Escape") {
            closemagnify();
        }
    });

    /* Adapted from Watermelon UI Expandable Event Card (MIT License) - https://ui.watermelon.sh/animated-components/expandable-event-card */
    (function initHomepageEventsShowcase() {
        var stageEl = document.getElementById('home_events_stage');
        var viewportEl = document.getElementById('home_events_viewport');
        var prevBtn = document.getElementById('home_events_prev');
        var nextBtn = document.getElementById('home_events_next');
        var dotsEl = document.getElementById('home_events_dots');
        var counterEl = document.getElementById('home_events_counter');
        var emptyEl = document.getElementById('home_events_empty');
        if (!stageEl || !viewportEl) return;

        var COVER_GALLERY = [
            '/images/gallery/classroom-learning.jpg',
            '/images/gallery/arts-crafts.jpg',
            '/images/gallery/sports-futsal.jpg',
            '/images/gallery/shared-meals.jpg',
            '/images/gallery/farm-outing.jpg',
            '/images/gallery/campus-life.jpg'
        ];

        var state = {
            events: [],
            registrations: [],
            activeIndex: 0,
            lastVisibleCount: 0
        };

        var modalState = {
            overlay: null,
            backdrop: null,
            dialog: null,
            sourceEl: null,
            openId: null,
            isClosing: false,
            previousBodyOverflow: ''
        };

        function esc(value) {
            return String(value ?? '').replace(/[&<>"']/g, function(ch) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[ch];
            });
        }

        function prefersReducedMotion() {
            return typeof window.matchMedia === 'function'
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        }

        function parseEventDescriptionAndImage(rawDesc) {
            var raw = String(rawDesc || '');
            var match = raw.match(/\[IMAGE:([^\]]+)\]/);
            var imageUrl = match ? match[1].trim() : null;
            var cleanText = raw.replace(/\s*\[IMAGE:[^\]]+\]/g, '').trim();
            return { text: cleanText, imageUrl: imageUrl };
        }

        function getHomeEventCoverImage(ev, parsedImageUrl) {
            if (parsedImageUrl) return parsedImageUrl;
            var text = (String(ev && ev.Title || '') + ' ' + String(ev && ev.Event_Type || '') + ' ' + String(ev && ev.Description || '')).toLowerCase();
            if (/\b(tutor|study|academic|stem|reading|school|education|tuition|homework|workshop)\b/.test(text)) {
                return '/images/gallery/classroom-learning.jpg';
            }
            if (/\b(art|craft|paint|draw|music|creative|culture|cultural)\b/.test(text)) {
                return '/images/gallery/arts-crafts.jpg';
            }
            if (/\b(sport|futsal|football|soccer|badminton|game|tournament|fitness|recreation)\b/.test(text)) {
                return '/images/gallery/sports-futsal.jpg';
            }
            if (/\b(meal|food|cook|dinner|lunch|breakfast|feast|banquet|festival|celebration)\b/.test(text)) {
                return '/images/gallery/shared-meals.jpg';
            }
            if (/\b(farm|outing|garden|nature|park|trip|picnic|camp|outdoor|excursion)\b/.test(text)) {
                return '/images/gallery/farm-outing.jpg';
            }
            var idx = Math.abs(Number(ev && ev.Event_ID) || 0) % COVER_GALLERY.length;
            return COVER_GALLERY[idx];
        }

        function formatEventDate(raw) {
            if (!raw) return 'Upcoming';
            var parsed = new Date(String(raw).replace(' ', 'T'));
            if (Number.isNaN(parsed.getTime())) return String(raw).slice(0, 16);
            return parsed.toLocaleString('en-MY', {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit'
            });
        }

        function isPastEvent(ev) {
            var status = String(ev && ev.Status || 'Upcoming');
            if (/completed|closed|ended|past/i.test(status)) return true;
            if (!ev || !ev.Start_At) return false;
            var start = new Date(String(ev.Start_At).replace(' ', 'T'));
            if (Number.isNaN(start.getTime())) return false;
            var today = new Date();
            today.setHours(0, 0, 0, 0);
            return start < today;
        }

        function onModalKeyDown(event) {
            if (event.key === 'Escape' && modalState.overlay) {
                event.preventDefault();
                closeHomeEventModal();
            }
        }

        function findActiveSlideById(evId) {
            if (evId === null || evId === undefined) return null;
            var slides = viewportEl.querySelectorAll('.home-event-slide[data-home-event-id]');
            for (var i = 0; i < slides.length; i++) {
                if (slides[i].getAttribute('data-home-event-id') === String(evId)) {
                    return slides[i];
                }
            }
            return null;
        }

        function cleanupModalImmediate() {
            document.removeEventListener('keydown', onModalKeyDown);
            if (modalState.sourceEl) {
                modalState.sourceEl.classList.remove('is-expanding-source');
            }
            if (modalState.overlay && modalState.overlay.parentNode) {
                modalState.overlay.parentNode.removeChild(modalState.overlay);
            }
            document.body.style.overflow = modalState.previousBodyOverflow;
            modalState.overlay = null;
            modalState.backdrop = null;
            modalState.dialog = null;
            modalState.sourceEl = null;
            modalState.openId = null;
            modalState.isClosing = false;
        }

        function buildEventModalHtml(ev) {
            var evId = Number(ev.Event_ID);
            var regs = state.registrations.filter(function(r) {
                return Number(r.Event_Id) === evId;
            }).length;
            var cap = Number(ev.Capacity) || 0;
            var slotsText = cap > 0
                ? regs + ' / ' + cap + ' volunteers joined'
                : regs + ' volunteers joined';
            var parsed = parseEventDescriptionAndImage(ev.Description);
            var coverSrc = getHomeEventCoverImage(ev, parsed.imageUrl);
            var startText = formatEventDate(ev.Start_At);
            var endText = ev.End_At ? ' to ' + formatEventDate(ev.End_At) : '';
            var isPast = isPastEvent(ev);

            return '' +
                '<button type="button" class="home-event-modal-close" aria-label="Close event details">' +
                    '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                        '<path d="M18 6 6 18" />' +
                        '<path d="m6 6 12 12" />' +
                    '</svg>' +
                '</button>' +
                '<div class="home-event-modal-cover">' +
                    '<img src="' + esc(coverSrc) + '" alt="' + esc(ev.Title || 'Volunteer Event') + '">' +
                '</div>' +
                '<div class="home-event-modal-body">' +
                    '<div class="home-event-modal-head">' +
                        '<h3 id="home-event-modal-title" class="home-event-modal-title">' + esc(ev.Title || 'Community Event') + '</h3>' +
                        '<div class="home-event-modal-sub">' + esc(ev.Event_Type || 'Volunteer Program') + ' · ' + esc(startText) + '</div>' +
                    '</div>' +
                    '<div class="home-event-modal-content">' +
                        '<p class="home-event-modal-desc">' + esc(parsed.text || 'Join our campus event for resident children and community volunteers.') + '</p>' +
                        '<div class="home-event-detail-list">' +
                            '<div class="home-event-detail-item">' +
                                '<i class="fas fa-calendar-day" aria-hidden="true"></i>' +
                                '<div>' +
                                    '<span class="home-event-detail-label">Schedule</span>' +
                                    '<strong>' + esc(startText + endText) + '</strong>' +
                                '</div>' +
                            '</div>' +
                            '<div class="home-event-detail-item">' +
                                '<i class="fas fa-location-dot" aria-hidden="true"></i>' +
                                '<div>' +
                                    '<span class="home-event-detail-label">Location</span>' +
                                    '<strong>' + esc(ev.Location || 'HopeHaven Campus') + '</strong>' +
                                '</div>' +
                            '</div>' +
                            '<div class="home-event-detail-item">' +
                                '<i class="fas fa-users" aria-hidden="true"></i>' +
                                '<div>' +
                                    '<span class="home-event-detail-label">Capacity</span>' +
                                    '<strong>' + esc(slotsText) + '</strong>' +
                                '</div>' +
                            '</div>' +
                            '<div class="home-event-detail-item">' +
                                '<i class="fas fa-circle-check" aria-hidden="true"></i>' +
                                '<div>' +
                                    '<span class="home-event-detail-label">Status</span>' +
                                    '<strong>' + esc(ev.Status || 'Upcoming') + '</strong>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="home-event-modal-actions">' +
                            '<span class="home-event-pill ' + (isPast ? 'is-past' : 'is-active') + '">' + esc(ev.Status || 'Upcoming') + '</span>' +
                            '<a href="/register?event=' + encodeURIComponent(String(evId)) + '" class="home-event-modal-cta">' +
                                'Join This Event <i class="fas fa-arrow-right" aria-hidden="true"></i>' +
                            '</a>' +
                        '</div>' +
                    '</div>' +
                '</div>';
        }

        function openHomeEventModal(cardEl, ev) {
            if (!ev || modalState.isClosing) return;
            if (modalState.overlay) {
                cleanupModalImmediate();
            }

            var sourceRect = cardEl && typeof cardEl.getBoundingClientRect === 'function'
                ? cardEl.getBoundingClientRect()
                : null;

            var overlay = document.createElement('div');
            overlay.className = 'home-event-modal-overlay';

            var backdrop = document.createElement('div');
            backdrop.className = 'home-event-modal-backdrop';
            backdrop.addEventListener('click', function() {
                closeHomeEventModal();
            });

            var dialog = document.createElement('div');
            dialog.className = 'home-event-modal';
            dialog.setAttribute('role', 'dialog');
            dialog.setAttribute('aria-modal', 'true');
            dialog.setAttribute('aria-labelledby', 'home-event-modal-title');
            dialog.innerHTML = buildEventModalHtml(ev);

            overlay.appendChild(backdrop);
            overlay.appendChild(dialog);

            modalState.previousBodyOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            document.body.appendChild(overlay);

            if (cardEl) {
                cardEl.classList.add('is-expanding-source');
            }

            modalState.overlay = overlay;
            modalState.backdrop = backdrop;
            modalState.dialog = dialog;
            modalState.sourceEl = cardEl || null;
            modalState.openId = ev.Event_ID;
            modalState.isClosing = false;

            var closeBtn = dialog.querySelector('.home-event-modal-close');
            if (closeBtn) {
                closeBtn.addEventListener('click', function() {
                    closeHomeEventModal();
                });
            }
            document.addEventListener('keydown', onModalKeyDown);

            var targetRect = dialog.getBoundingClientRect();
            var contentEl = dialog.querySelector('.home-event-modal-content');

            if (!prefersReducedMotion() && sourceRect && targetRect.width > 0 && targetRect.height > 0 && dialog.animate) {
                var dx = sourceRect.left - targetRect.left;
                var dy = sourceRect.top - targetRect.top;
                var sx = Math.max(0.15, sourceRect.width / targetRect.width);
                var sy = Math.max(0.15, sourceRect.height / targetRect.height);

                backdrop.animate(
                    [{ opacity: 0 }, { opacity: 1 }],
                    { duration: 240, easing: 'ease-out', fill: 'both' }
                );

                dialog.style.transformOrigin = 'top left';
                var morph = dialog.animate(
                    [
                        { transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(' + sx + ', ' + sy + ')' },
                        { transform: 'translate(0, 0) scale(1, 1)' }
                    ],
                    { duration: 380, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
                );
                morph.finished.then(function() {
                    if (modalState.dialog === dialog) {
                        dialog.style.transformOrigin = '';
                    }
                }, function() {});

                if (contentEl && contentEl.animate) {
                    contentEl.animate(
                        [
                            { opacity: 0, transform: 'translateY(20px)', filter: 'blur(4px)' },
                            { opacity: 1, transform: 'translateY(0)', filter: 'blur(0px)' }
                        ],
                        { duration: 300, delay: 100, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
                    );
                }
            }

            if (closeBtn) {
                closeBtn.focus({ preventScroll: true });
            }
        }

        function closeHomeEventModal() {
            if (!modalState.overlay || modalState.isClosing) return;

            var overlay = modalState.overlay;
            var backdrop = modalState.backdrop;
            var dialog = modalState.dialog;
            var sourceEl = findActiveSlideById(modalState.openId) || modalState.sourceEl;

            if (prefersReducedMotion() || !dialog || !dialog.animate) {
                cleanupModalImmediate();
                if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                    sourceEl.focus({ preventScroll: true });
                }
                return;
            }

            modalState.isClosing = true;
            document.removeEventListener('keydown', onModalKeyDown);

            var contentEl = dialog.querySelector('.home-event-modal-content');
            if (contentEl && contentEl.animate) {
                contentEl.animate(
                    [
                        { opacity: 1, transform: 'translateY(0)', filter: 'blur(0px)' },
                        { opacity: 0, transform: 'translateY(10px)', filter: 'blur(4px)' }
                    ],
                    { duration: 150, easing: 'ease-in', fill: 'both' }
                );
            }

            if (backdrop && backdrop.animate) {
                backdrop.animate(
                    [{ opacity: 1 }, { opacity: 0 }],
                    { duration: 240, easing: 'ease-in', fill: 'both' }
                );
            }

            var finishClose = function() {
                if (sourceEl) {
                    sourceEl.classList.remove('is-expanding-source');
                }
                if (overlay.parentNode) {
                    overlay.parentNode.removeChild(overlay);
                }
                document.body.style.overflow = modalState.previousBodyOverflow;
                modalState.overlay = null;
                modalState.backdrop = null;
                modalState.dialog = null;
                modalState.sourceEl = null;
                modalState.openId = null;
                modalState.isClosing = false;

                if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                    sourceEl.focus({ preventScroll: true });
                }
            };

            var targetRect = sourceEl && document.body.contains(sourceEl)
                ? sourceEl.getBoundingClientRect()
                : null;
            var currentRect = dialog.getBoundingClientRect();

            if (targetRect && targetRect.width > 0 && targetRect.height > 0 && currentRect.width > 0 && currentRect.height > 0) {
                var dx = targetRect.left - currentRect.left;
                var dy = targetRect.top - currentRect.top;
                var sx = Math.max(0.15, targetRect.width / currentRect.width);
                var sy = Math.max(0.15, targetRect.height / currentRect.height);

                dialog.style.transformOrigin = 'top left';
                var reverseMorph = dialog.animate(
                    [
                        { transform: 'translate(0, 0) scale(1, 1)', opacity: 1 },
                        { transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(' + sx + ', ' + sy + ')', opacity: 0.7 }
                    ],
                    { duration: 280, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
                );
                reverseMorph.finished.then(finishClose, finishClose);
                return;
            }

            var fadeOut = dialog.animate(
                [
                    { opacity: 1, transform: 'scale(1)' },
                    { opacity: 0, transform: 'scale(0.95)' }
                ],
                { duration: 200, easing: 'ease-in', fill: 'both' }
            );
            fadeOut.finished.then(finishClose, finishClose);
        }

        function renderDots() {
            if (!dotsEl) return;
            if (state.events.length <= 1) {
                dotsEl.hidden = true;
                dotsEl.innerHTML = '';
                return;
            }
            dotsEl.hidden = false;
            dotsEl.innerHTML = state.events.map(function(ev, index) {
                var activeClass = index === state.activeIndex ? ' is-active' : '';
                return '<button type="button" class="home-event-dot' + activeClass + '" role="tab" aria-selected="' + (index === state.activeIndex ? 'true' : 'false') + '" aria-label="Show event ' + (index + 1) + ': ' + esc(ev.Title || 'Community Event') + '" data-dot-index="' + index + '"></button>';
            }).join('');

            dotsEl.querySelectorAll('.home-event-dot[data-dot-index]').forEach(function(dotBtn) {
                dotBtn.addEventListener('click', function() {
                    var targetIndex = Number(dotBtn.getAttribute('data-dot-index'));
                    if (Number.isNaN(targetIndex) || targetIndex === state.activeIndex) return;
                    var dir = targetIndex > state.activeIndex ? 1 : -1;
                    state.activeIndex = targetIndex;
                    renderActiveSlide(dir);
                });
            });
        }

        function getVisibleCount() {
            if (!state.events.length) return 0;
            if (window.innerWidth <= 640) return Math.min(1, state.events.length);
            if (window.innerWidth <= 1080) return Math.min(2, state.events.length);
            return Math.min(3, state.events.length);
        }

        function renderActiveSlide(direction) {
            if (!state.events.length) return;
            var visibleCount = getVisibleCount();
            state.lastVisibleCount = visibleCount;

            if (counterEl) {
                counterEl.hidden = false;
                if (visibleCount > 1 && state.events.length > visibleCount) {
                    var startNum = state.activeIndex + 1;
                    var endNum = ((state.activeIndex + visibleCount - 1) % state.events.length) + 1;
                    counterEl.textContent = startNum + '–' + endNum + ' / ' + state.events.length;
                } else {
                    counterEl.textContent = (state.activeIndex + 1) + ' / ' + state.events.length;
                }
            }
            if (prevBtn) prevBtn.disabled = state.events.length <= 1;
            if (nextBtn) nextBtn.disabled = state.events.length <= 1;

            var slideEntries = [];
            for (var offset = 0; offset < visibleCount; offset++) {
                var idx = (state.activeIndex + offset) % state.events.length;
                slideEntries.push(state.events[idx]);
            }

            var slidesHtml = slideEntries.map(function(ev) {
                var evId = Number(ev.Event_ID);
                var regs = state.registrations.filter(function(r) {
                    return Number(r.Event_Id) === evId;
                }).length;
                var cap = Number(ev.Capacity) || 0;
                var slotsText = cap > 0 ? regs + ' / ' + cap + ' spots' : regs + ' joined';
                var parsed = parseEventDescriptionAndImage(ev.Description);
                var coverSrc = getHomeEventCoverImage(ev, parsed.imageUrl);
                var startText = formatEventDate(ev.Start_At);
                var isPast = isPastEvent(ev);

                return '' +
                    '<article class="home-event-slide" data-home-event-id="' + esc(evId) + '" role="button" tabindex="0" aria-label="Open details for ' + esc(ev.Title || 'Community Event') + '">' +
                        '<img class="home-event-slide-img" src="' + esc(coverSrc) + '" alt="' + esc(ev.Title || 'Community Event') + '">' +
                        '<div class="home-event-scrim" aria-hidden="true"></div>' +
                        '<div class="home-event-overlay-top">' +
                            '<span class="home-event-pill is-type">' + esc(ev.Event_Type || 'Community Care') + '</span>' +
                            '<span class="home-event-pill ' + (isPast ? 'is-past' : 'is-active') + '">' + esc(ev.Status || 'Upcoming') + '</span>' +
                        '</div>' +
                        '<div class="home-event-overlay-body">' +
                            '<h3>' + esc(ev.Title || 'Community Event') + '</h3>' +
                            '<p class="home-event-overlay-desc">' + esc(parsed.text || 'Join our campus event for resident children and community volunteers.') + '</p>' +
                            '<div class="home-event-overlay-meta">' +
                                '<div class="home-event-overlay-meta-items">' +
                                    '<span><i class="fa-regular fa-clock" aria-hidden="true"></i> ' + esc(startText) + '</span>' +
                                    '<span><i class="fa-solid fa-users" aria-hidden="true"></i> ' + esc(slotsText) + '</span>' +
                                '</div>' +
                                '<span class="home-event-overlay-cue">Details <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span>' +
                            '</div>' +
                        '</div>' +
                    '</article>';
            }).join('');

            viewportEl.innerHTML = '<div class="home-events-track" data-cols="' + visibleCount + '" style="--home-events-cols: ' + visibleCount + ';">' + slidesHtml + '</div>';

            var trackEl = viewportEl.querySelector('.home-events-track');
            if (trackEl && direction && !prefersReducedMotion() && trackEl.animate) {
                trackEl.animate(
                    [
                        { opacity: 0.7, transform: 'translateX(' + (direction > 0 ? 18 : -18) + 'px)' },
                        { opacity: 1, transform: 'translateX(0)' }
                    ],
                    { duration: 240, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
                );
            }

            viewportEl.querySelectorAll('.home-event-slide[data-home-event-id]').forEach(function(slideEl, slotIndex) {
                var ev = slideEntries[slotIndex];
                if (!ev) return;

                slideEl.addEventListener('click', function() {
                    openHomeEventModal(slideEl, ev);
                });

                slideEl.addEventListener('keydown', function(event) {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        openHomeEventModal(slideEl, ev);
                    } else if (event.key === 'ArrowLeft' && !modalState.overlay && state.events.length > 1) {
                        event.preventDefault();
                        stepSlide(-1);
                    } else if (event.key === 'ArrowRight' && !modalState.overlay && state.events.length > 1) {
                        event.preventDefault();
                        stepSlide(1);
                    }
                });
            });

            renderDots();
        }

        function stepSlide(delta) {
            if (state.events.length <= 1) return;
            state.activeIndex = (state.activeIndex + delta + state.events.length) % state.events.length;
            renderActiveSlide(delta);
        }

        var resizeTimer = null;
        window.addEventListener('resize', function() {
            if (!state.events.length) return;
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                if (!modalState.overlay && getVisibleCount() !== state.lastVisibleCount) {
                    renderActiveSlide(0);
                }
            }, 120);
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', function() {
                stepSlide(-1);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function() {
                stepSlide(1);
            });
        }

        function loadHomeEvents() {
            fetch('/staff-volunteer-data', { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                .then(function(res) { return res.ok ? res.json() : null; })
                .then(function(data) {
                    if (!data || !Array.isArray(data.event) || !data.event.length) return;

                    var list = data.event.filter(function(ev) {
                        return ev && !/cancelled|canceled/i.test(String(ev.Status || ''));
                    });
                    if (!list.length) list = data.event.slice();
                    list.sort(function(a, b) {
                        var pastDiff = Number(isPastEvent(a)) - Number(isPastEvent(b));
                        if (pastDiff !== 0) return pastDiff;
                        return Number(b.Event_ID || 0) - Number(a.Event_ID || 0);
                    });

                    state.events = list;
                    state.registrations = Array.isArray(data['event-registration']) ? data['event-registration'] : [];
                    state.activeIndex = Math.min(state.activeIndex || 0, Math.max(0, list.length - 1));

                    if (emptyEl) emptyEl.hidden = true;
                    stageEl.hidden = false;
                    renderActiveSlide(0);

                    if (modalState.overlay && modalState.dialog && modalState.openId !== null && !modalState.isClosing) {
                        var updatedEv = list.find(function(item) {
                            return Number(item.Event_ID) === Number(modalState.openId);
                        });
                        if (updatedEv) {
                            modalState.dialog.innerHTML = buildEventModalHtml(updatedEv);
                            var closeBtn = modalState.dialog.querySelector('.home-event-modal-close');
                            if (closeBtn) {
                                closeBtn.addEventListener('click', function() {
                                    closeHomeEventModal();
                                });
                            }
                        }
                    }
                })
                .catch(function() {});
        }

        loadHomeEvents();
        window.addEventListener('storage', function(event) {
            if (event.key === 'hopehaven_mysql_sync_ts') loadHomeEvents();
        });
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'visible') loadHomeEvents();
        });
    })();

    // Contact / Inquiry Form (Saves Volunteer inquiries directly to MySQL)
    $("#inquiry_form").on("submit", function(e) {
        e.preventDefault();
        var form = $(this);
        var submitBtn = form.find("button[type='submit']");
        var originalBtnText = submitBtn.html();
        var name = form.find("input[name='name']").val().trim();
        var email = form.find("input[name='email']").val().trim();
        var phone = form.find("input[name='phone']").val().trim();
        var inquiryType = form.find("select[name='inquiry_type']").val();

        submitBtn.prop("disabled", true).html('<i class="fas fa-spinner fa-spin"></i> Submitting...');

        var csrf = $('meta[name="csrf-token"]').attr('content') || '';
        var requestPromise = Promise.resolve();
        if (inquiryType === 'volunteer') {
            requestPromise = fetch('/staff-volunteer-data/personnel', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({
                    type: 'volunteer',
                    Name: name,
                    Email: email || null,
                    Contact_Number: phone || null
                })
            });
        } else if (inquiryType === 'donation' || inquiryType === 'sponsor') {
            var msgText = form.find("textarea[name='message']").val().trim();
            requestPromise = fetch('/donation-data/contribution', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({
                    Donor_name: name,
                    Contact_number: phone || null,
                    Email: email || null,
                    Donation_Type: inquiryType === 'sponsor' ? 'Child Sponsorship' : 'In-Kind / Material',
                    Amount: 0,
                    Item_name: (msgText || 'Public Donation Inquiry').slice(0, 100),
                    Quantity: 1,
                    Orphanage_Id: 1
                })
            });
        }

        requestPromise.finally(function() {
            submitBtn.prop("disabled", false).html(originalBtnText);
            showToast("Thank you for reaching out! Your message has been received.", true);
            form[0].reset();
        });
    });
});
