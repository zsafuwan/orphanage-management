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

// Lightbox magnify functions
function magnify(imglink, captionText) {
    $("#img_here").css("background", "url('" + imglink + "') center center");
    $("#magnify_caption").text(captionText || "HopeHaven Orphanage Activities");
    $("#magnify").css("display", "flex");
    $("#magnify").addClass("animated fadeIn");
    setTimeout(function() {
        $("#magnify").removeClass("animated fadeIn");
    }, 500);
}

function closemagnify() {
    $("#magnify").addClass("animated fadeOut");
    setTimeout(function() {
        $("#magnify").css("display", "none");
        $("#magnify").removeClass("animated fadeOut");
        $("#img_here").css("background", "url('') center center");
    }, 500);
}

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

    // Load upcoming events from MySQL onto the homepage event card
    fetch('/staff-volunteer-data', { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
        .then(function(res) { return res.ok ? res.json() : null; })
        .then(function(data) {
            if (!data || !Array.isArray(data.event) || !data.event.length) return;
            var statusEl = document.querySelector('#events .home-event-status');
            if (statusEl) {
                statusEl.style.display = 'none';
            }

            var listEl = document.getElementById('home_events_list');
            if (listEl) {
                var regs = Array.isArray(data['event-registration']) ? data['event-registration'] : [];
                var escHtml = function(str) { return $('<div>').text(str || '').html(); };
                listEl.innerHTML = data.event.slice(0, 6).map(function(ev) {
                    var regCount = regs.filter(function(r) { return Number(r.Event_Id) === Number(ev.Event_ID); }).length;
                    var dateText = ev.Start_At ? String(ev.Start_At).slice(0, 16) : 'Upcoming';
                    var rawDesc = String(ev.Description || '');
                    var imgMatch = rawDesc.match(/\[IMAGE:([^\]]+)\]/);
                    var imageUrl = imgMatch ? imgMatch[1].trim() : null;
                    var cleanDesc = rawDesc.replace(/\s*\[IMAGE:[^\]]+\]/g, '').trim();
                    var imageHtml = imageUrl
                        ? '<div style="margin: -4px -4px 12px -4px; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8d8; background: #f3f5e9;">' +
                              '<img src="' + escHtml(imageUrl) + '" alt="' + escHtml(ev.Title) + '" onclick="magnify(this.src, \'' + escHtml(ev.Title).replace(/'/g, "\\'") + '\')" style="width: 100%; height: 170px; object-fit: cover; display: block; cursor: pointer;">' +
                          '</div>'
                        : '';
                    return '<div style="background: #fafbf5; border: 1px solid #e2e8d8; border-radius: 16px; padding: 14px 16px;">' +
                        imageHtml +
                        '<div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px;">' +
                            '<span style="font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; color: #78639d; background: #efeafa; padding: 3px 8px; border-radius: 6px;">' + escHtml(ev.Event_Type || 'Community Care') + '</span>' +
                            '<span style="font-size: 11px; color: #306044; font-weight: 700;">' + escHtml(ev.Status || 'Upcoming') + '</span>' +
                        '</div>' +
                        '<h3 style="font-size: 15.5px; font-weight: 800; color: #254331; margin: 0 0 6px 0; line-height: 1.3;">' + escHtml(ev.Title) + '</h3>' +
                        '<p style="font-size: 12.5px; color: #697461; margin: 0 0 10px 0; line-height: 1.45;">' + escHtml(cleanDesc || 'Join our campus event for children and volunteers.') + '</p>' +
                        '<div style="font-size: 11.5px; color: #57733d; display: flex; flex-wrap: wrap; gap: 10px; border-top: 1px solid #e9eee0; padding-top: 8px;">' +
                            '<span><i class="fa-solid fa-location-dot"></i> ' + escHtml(ev.Location || 'HopeHaven Campus') + '</span>' +
                            '<span><i class="fa-regular fa-clock"></i> ' + escHtml(dateText) + '</span>' +
                            '<span><i class="fa-solid fa-users"></i> ' + regCount + '/' + escHtml(ev.Capacity || 30) + ' spots</span>' +
                        '</div>' +
                    '</div>';
                }).join('');
            }
        })
        .catch(function() {});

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
