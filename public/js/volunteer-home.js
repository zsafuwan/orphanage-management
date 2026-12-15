(() => {
    'use strict';

    const MALAYSIA_HOMES = [
        {
            id: 'rumah-aman-sg-buloh',
            name: 'Rumah Aman Children\'s Home',
            city: 'Sungai Buloh',
            state: 'Selangor',
            address: 'Saujana Utama, Sungai Buloh, Selangor',
            focus: 'Education, boarding care & mentorship',
            lat: 3.2044,
            lng: 101.4777
        },
        {
            id: 'rumah-kids-subang',
            name: 'Rumah K.I.D.S.',
            city: 'Subang Jaya',
            state: 'Selangor',
            address: 'USJ 2, Subang Jaya, Selangor',
            focus: 'Weekend crafts, futsal & academic tutoring',
            lat: 3.0493,
            lng: 101.5855
        },
        {
            id: 'rumah-hope-pj',
            name: 'Rumah Hope Sanctuary',
            city: 'Petaling Jaya',
            state: 'Selangor',
            address: 'Taman Paramount, Petaling Jaya, Selangor',
            focus: 'Primary tuition, meals & recreation',
            lat: 3.1066,
            lng: 101.6228
        },
        {
            id: 'rumah-sayangan-cheras',
            name: 'Rumah Sayangan Cheras',
            city: 'Cheras',
            state: 'Kuala Lumpur',
            address: 'Taman Billion, Cheras, Kuala Lumpur',
            focus: 'Family-style residential care & study halls',
            lat: 3.0998,
            lng: 101.7376
        },
        {
            id: 'rumah-mary-setapak',
            name: 'Pertubuhan Kebajikan Anak Yatim Mary',
            city: 'Setapak',
            state: 'Kuala Lumpur',
            address: 'Taman Setapak, Kuala Lumpur',
            focus: 'Health checks, tutoring & community outings',
            lat: 3.2055,
            lng: 101.7204
        },
        {
            id: 'rumah-kasih-melaka',
            name: 'Rumah Anak Yatim Kasih',
            city: 'Melaka Tengah',
            state: 'Melaka',
            address: 'Bukit Baru, Melaka',
            focus: 'Study camps, vocational skills & care',
            lat: 2.2145,
            lng: 102.2738
        },
        {
            id: 'st-joseph-penang',
            name: 'St. Joseph\'s Home Penang',
            city: 'George Town',
            state: 'Penang',
            address: 'Jalan Tanjong Tokong, George Town, Penang',
            focus: 'School homework help & weekend arts',
            lat: 5.4414,
            lng: 100.3082
        },
        {
            id: 'kalvari-jb',
            name: 'Pusat Kebajikan Kalvari',
            city: 'Johor Bahru',
            state: 'Johor',
            address: 'Taman Pelangi, Johor Bahru, Johor',
            focus: 'Youth tuition & community meal support',
            lat: 1.4847,
            lng: 103.7675
        }
    ];

    const ORPHANAGE_FALLBACK = {
        1: { Name: 'Rumah Anak Yatim Kasih', Address: 'Melaka' },
        2: { Name: 'Rumah Kebajikan Harapan', Address: 'Kuala Lumpur' }
    };

    const MONTH_LABELS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    const state = {
        activeRegion: 'all',
        userLocation: null,
        selectedHomeId: MALAYSIA_HOMES[0].id,
        selectedDonorId: 'all',
        selectedYear: null,
        monthlyChart: null,
        historyTab: 'all',
        historyQuery: '',
        events: [],
        registrations: [],
        attendances: [],
        volunteers: [],
        donors: [],
        donations: [],
        donationItems: [],
        donationAllocations: [],
        receipts: [],
        orphanages: []
    };

    const esc = val => String(val ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[c]));

    const formatRm = amount => 'RM ' + Number(amount || 0).toLocaleString('en-MY', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    function formatDate(raw) {
        if (!raw) return 'Schedule TBA';
        const d = new Date(String(raw).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(raw);
        return d.toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function haversineKm(lat1, lng1, lat2, lng2) {
        const toRad = deg => deg * (Math.PI / 180);
        const R = 6371;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat / 2) ** 2
            + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
        return 2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function inferMalaysiaCoords(address) {
        const addr = String(address || '').toLowerCase();
        if (addr.includes('melaka')) return {state: 'Melaka', lat: 2.1896, lng: 102.2501};
        if (addr.includes('kuala lumpur') || addr.includes('kl')) return {state: 'Kuala Lumpur', lat: 3.1390, lng: 101.6869};
        if (addr.includes('penang') || addr.includes('pulau pinang')) return {state: 'Penang', lat: 5.4164, lng: 100.3327};
        if (addr.includes('johor')) return {state: 'Johor', lat: 1.4927, lng: 103.7414};
        if (addr.includes('perak') || addr.includes('ipoh')) return {state: 'Perak', lat: 4.5975, lng: 101.0901};
        if (addr.includes('pahang') || addr.includes('kuantan')) return {state: 'Pahang', lat: 3.8077, lng: 103.3260};
        return {state: 'Selangor', lat: 3.0738, lng: 101.5183};
    }

    function computeNearbyList() {
        const dbHomes = (state.orphanages || []).map(o => {
            const name = String(o.Name || 'HopeHaven Home').trim();
            const address = String(o.Address || 'Malaysia').trim();
            const inferred = inferMalaysiaCoords(address);
            return {
                id: 'db-home-' + String(o.Orphanage_Id || name),
                name,
                city: address.split(',')[0].trim() || inferred.state,
                state: inferred.state,
                address,
                focus: 'Registered HopeHaven Partner Home',
                lat: inferred.lat,
                lng: inferred.lng
            };
        });

        const seenNames = new Set(dbHomes.map(h => h.name.toLowerCase()));
        const combined = [
            ...dbHomes,
            ...MALAYSIA_HOMES.filter(h => !seenNames.has(String(h.name).trim().toLowerCase()))
        ];

        let items = combined.map(home => {
            const distanceKm = state.userLocation
                ? haversineKm(state.userLocation.lat, state.userLocation.lng, home.lat, home.lng)
                : null;
            return { ...home, distanceKm };
        });

        if (state.activeRegion !== 'all') {
            items = items.filter(h => h.state === state.activeRegion);
        }

        if (state.userLocation) {
            items.sort((a, b) => a.distanceKm - b.distanceKm);
        }

        return items;
    }

    function selectHome(home) {
        if (!home) return;
        state.selectedHomeId = home.id;

        const mapFrame = document.getElementById('vh_map_iframe');
        const mapName = document.getElementById('vh_map_selected_name');
        const mapAddr = document.getElementById('vh_map_selected_address');
        const mapLink = document.getElementById('vh_map_directions_link');

        if (mapFrame) {
            const query = encodeURIComponent(`${home.name}, ${home.address}`);
            mapFrame.src = `https://www.google.com/maps?q=${query}&output=embed&ll=${home.lat},${home.lng}&z=13`;
            mapFrame.title = `Google Maps: ${home.name}`;
        }
        if (mapName) mapName.textContent = home.name;
        if (mapAddr) {
            mapAddr.textContent = home.distanceKm !== null
                ? `${home.address} · ${home.distanceKm.toFixed(1)} km away`
                : home.address;
        }
        if (mapLink) {
            mapLink.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(home.name + ' ' + home.address)}`;
        }
    }

    function renderNearbyOrphanages() {
        const listEl = document.getElementById('vh_orphanage_list');
        if (!listEl) return;

        const items = computeNearbyList();
        if (items.length === 0) {
            listEl.innerHTML = '<div class="vh-empty-box">No listed children\'s homes in this state yet. Switch to All States to browse more homes.</div>';
            return;
        }

        const selected = items.find(h => h.id === state.selectedHomeId) || items[0];
        selectHome(selected);

        listEl.innerHTML = items.map(home => {
            const isSelected = home.id === selected.id;
            const badgeText = home.distanceKm !== null
                ? `${home.distanceKm.toFixed(1)} km`
                : home.state;
            const mapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(home.name + ' ' + home.address)}`;

            return `
                <article class="vh-home-card ${isSelected ? 'is-selected' : ''}" data-home-id="${esc(home.id)}" tabindex="0" role="button" aria-pressed="${isSelected ? 'true' : 'false'}">
                    <div class="vh-home-card-top">
                        <h3>${esc(home.name)}</h3>
                        <span class="vh-distance-pill">${esc(badgeText)}</span>
                    </div>
                    <div class="vh-home-meta">
                        <i class="fas fa-location-dot" aria-hidden="true"></i> ${esc(home.address)} &middot; ${esc(home.focus)}
                    </div>
                    <div class="vh-home-actions">
                        <span>Click to preview on map</span>
                        <a href="${esc(mapsUrl)}" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()">Open Google Maps <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                    </div>
                </article>
            `;
        }).join('');

        listEl.querySelectorAll('.vh-home-card[data-home-id]').forEach(card => {
            const pick = () => {
                const target = items.find(h => h.id === card.dataset.homeId);
                if (target) {
                    state.selectedHomeId = target.id;
                    renderNearbyOrphanages();
                }
            };
            card.addEventListener('click', pick);
            card.addEventListener('keydown', e => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    pick();
                }
            });
        });
    }

    function resolveDonationOrphanage(donationId) {
        const items = state.donationItems.filter(i => Number(i.Donation_id ?? i.Donation_Id) === Number(donationId));
        let orphanageId = 1;
        for (const item of items) {
            const alloc = state.donationAllocations.find(a => Number(a.Donation_Item_Id) === Number(item.Donation_Item_Id));
            if (alloc && alloc.Orphanage_Id) {
                orphanageId = Number(alloc.Orphanage_Id);
                break;
            }
        }
        const matched = state.orphanages.find(o => Number(o.Orphanage_Id) === orphanageId);
        const fallback = ORPHANAGE_FALLBACK[orphanageId];
        return {
            id: orphanageId,
            name: matched?.Name || fallback?.Name || `Orphanage Home #${orphanageId}`,
            address: matched?.Address || fallback?.Address || 'Malaysia'
        };
    }

    function getLoggedAccountDonations(donors, donations) {
        const isAuth = document.body?.dataset?.isAuthenticated === '1';
        const userEmail = String(document.body?.dataset?.userEmail || '').trim().toLowerCase();
        const rawName = String(document.body?.dataset?.userName || '').trim();
        const cleanName = rawName.replace(/\s*\([^)]+\)\s*$/, '').trim().toLowerCase();

        if (!isAuth || (!userEmail && !cleanName)) {
            return { donations: [], label: 'Your Account' };
        }

        const matchedDonorIds = new Set();
        donors.forEach(d => {
            const dEmail = String(d.Email || '').trim().toLowerCase();
            const dName = String(d.Donor_name || '').trim().toLowerCase();
            if ((userEmail && dEmail && dEmail === userEmail) || (cleanName && dName && dName === cleanName)) {
                matchedDonorIds.add(Number(d.Donor_Id));
            }
        });

        const ownDonations = donations.filter(d => matchedDonorIds.has(Number(d.Donor_Id)));
        return {
            donations: ownDonations,
            label: cleanName ? rawName.replace(/\s*\([^)]+\)\s*$/, '').trim() : (userEmail || 'Your Account')
        };
    }

    function populateDonationFilters() {
        const yearSelect = document.getElementById('vh_donation_year_select');
        const own = getLoggedAccountDonations(state.donors, state.donations);

        if (yearSelect) {
            const years = new Set();
            own.donations.forEach(d => {
                const yr = parseInt(String(d.Donation_Date || '').slice(0, 4), 10);
                if (!Number.isNaN(yr) && yr > 2000) years.add(yr);
            });
            if (years.size === 0) years.add(new Date().getFullYear());
            const sortedYears = [...years].sort((a, b) => b - a);

            yearSelect.innerHTML = sortedYears.map(y => `<option value="${y}">${y}</option>`).join('');
            if (!state.selectedYear || !sortedYears.includes(Number(state.selectedYear))) {
                state.selectedYear = String(sortedYears[0]);
            }
            yearSelect.value = String(state.selectedYear);
        }
    }

    function renderMonthlyChart(filteredDonations, activeYear, filterName) {
        const canvas = document.getElementById('vh_monthly_donation_chart');
        const subtitle = document.getElementById('vh_chart_subtitle');
        const monthlyTotals = new Array(12).fill(0);
        const monthlyCounts = new Array(12).fill(0);

        filteredDonations.forEach(d => {
            const rawDate = String(d.Donation_Date || '');
            const yr = parseInt(rawDate.slice(0, 4), 10);
            const month = parseInt(rawDate.slice(5, 7), 10);
            if (yr === Number(activeYear) && month >= 1 && month <= 12) {
                monthlyTotals[month - 1] += Number(d.Amount) || 0;
                monthlyCounts[month - 1] += 1;
            }
        });

        if (subtitle) {
            subtitle.textContent = `${filterName} · ${activeYear} monthly donations (RM)`;
        }

        if (!canvas || typeof window.Chart !== 'function') return;

        if (state.monthlyChart) {
            state.monthlyChart.data.datasets[0].data = monthlyTotals.map(v => Number(v.toFixed(2)));
            state.monthlyChart.update();
            return;
        }

        state.monthlyChart = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: MONTH_LABELS,
                datasets: [{
                    label: 'Donated (RM)',
                    data: monthlyTotals.map(v => Number(v.toFixed(2))),
                    backgroundColor: '#2f6145',
                    hoverBackgroundColor: '#234b35',
                    borderRadius: 8,
                    maxBarThickness: 32
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: ctx => {
                                const val = Number(ctx.parsed.y || 0);
                                const count = monthlyCounts[ctx.dataIndex] || 0;
                                return `RM ${val.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} (${count} gift${count === 1 ? '' : 's'})`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#edf0e8' },
                        ticks: {
                            color: '#5c6c60',
                            callback: v => 'RM ' + Number(v).toLocaleString('en-MY')
                        }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { color: '#46574a', font: { weight: '600' } }
                    }
                }
            }
        });
    }

    function renderDonationStats() {
        const donors = state.donors;
        const donations = state.donations;
        const volunteers = state.volunteers;
        const items = state.donationItems;

        const donorNames = new Set(donors.map(d => String(d.Donor_name || '').trim().toLowerCase()).filter(Boolean));
        const donorEmails = new Set(donors.map(d => String(d.Email || '').trim().toLowerCase()).filter(Boolean));

        const matchedVolunteers = volunteers.filter(v => {
            const vName = String(v.Name || '').trim().toLowerCase();
            const vEmail = String(v.Email || '').trim().toLowerCase();
            return (vName && donorNames.has(vName)) || (vEmail && donorEmails.has(vEmail));
        }).length;

        const donorIdsWhoDonated = new Set(donations.map(d => Number(d.Donor_Id)).filter(Boolean));
        const allUniqueDonors = Math.max(donorIdsWhoDonated.size, donors.length);
        const allTotalRaised = donations.reduce((sum, d) => sum + (Number(d.Amount) || 0), 0);

        const setText = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };

        setText('vh_kpi_donors_count', String(allUniqueDonors));
        setText('vh_kpi_donated_total', formatRm(allTotalRaised));
        setText('vh_hero_donors', String(allUniqueDonors));
        setText('vh_hero_raised', formatRm(allTotalRaised));

        const own = getLoggedAccountDonations(donors, donations);
        const filteredDonations = own.donations;
        const filterLabel = own.label;

        const filteredTotal = filteredDonations.reduce((sum, d) => sum + (Number(d.Amount) || 0), 0);
        const onlineGifts = filteredDonations.filter(d => /billplz|online/i.test(String(d.Donation_Type || ''))).length;

        const orphanageTotals = new Map();
        filteredDonations.forEach(don => {
            const home = resolveDonationOrphanage(don.Donation_Id);
            const current = orphanageTotals.get(home.id) || { ...home, total: 0, count: 0 };
            current.total += Number(don.Amount) || 0;
            current.count += 1;
            orphanageTotals.set(home.id, current);
        });
        const sortedOrphanages = [...orphanageTotals.values()].sort((a, b) => b.total - a.total);

        setText('vh_donation_total_highlight', formatRm(filteredTotal));
        setText('vh_stat_tx_count', `${filteredDonations.length} Recorded Gift${filteredDonations.length === 1 ? '' : 's'}`);
        setText('vh_stat_orphanages_supported', `${sortedOrphanages.length} Home${sortedOrphanages.length === 1 ? '' : 's'}`);
        setText('vh_stat_billplz_count', `${onlineGifts} Billplz Online Payment${onlineGifts === 1 ? '' : 's'}`);
        setText('vh_stat_donor_total', `${filteredDonations.length} Donation${filteredDonations.length === 1 ? '' : 's'} by ${filterLabel}`);
        setText('vh_stat_volunteers_count', `${volunteers.length} Registered Volunteer${volunteers.length === 1 ? '' : 's'}`);

        const activeYear = state.selectedYear || String(new Date().getFullYear());
        renderMonthlyChart(filteredDonations, activeYear, filterLabel);

        const homeListEl = document.getElementById('vh_orphanage_donations_list');
        if (homeListEl) {
            if (sortedOrphanages.length === 0) {
                homeListEl.innerHTML = '<div class="vh-empty-box">No orphanage donation records for this selection yet.</div>';
            } else {
                homeListEl.innerHTML = sortedOrphanages.map(home => {
                    const sharePct = filteredTotal > 0 ? Math.min(100, Math.round((home.total / filteredTotal) * 100)) : 0;
                    return `
                        <div class="vh-donated-home-item">
                            <div class="vh-donated-home-top">
                                <div>
                                    <strong>${esc(home.name)}</strong>
                                    <span><i class="fas fa-location-dot" aria-hidden="true"></i> ${esc(home.address)} &middot; ${home.count} gift${home.count === 1 ? '' : 's'}</span>
                                </div>
                                <div class="vh-donated-home-amount">
                                    <strong>${esc(formatRm(home.total))}</strong>
                                    <span>${sharePct}% share</span>
                                </div>
                            </div>
                            <div class="vh-donated-home-bar" aria-hidden="true">
                                <div class="vh-donated-home-fill" style="width: ${sharePct}%;"></div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        const listEl = document.getElementById('vh_recent_donations_list');
        if (!listEl) return;

        if (filteredDonations.length === 0) {
            listEl.innerHTML = '<div class="vh-empty-box">No donation records logged yet. Be the first volunteer to support a fund!</div>';
            return;
        }

        const recent = [...filteredDonations].sort((a, b) => Number(b.Donation_Id) - Number(a.Donation_Id)).slice(0, 5);
        listEl.innerHTML = recent.map(don => {
            const donor = donors.find(d => Number(d.Donor_Id) === Number(don.Donor_Id));
            const item = items.find(i => Number(i.Donation_id ?? i.Donation_Id) === Number(don.Donation_Id));
            const home = resolveDonationOrphanage(don.Donation_Id);
            const donorLabel = donor ? donor.Donor_name : 'Community Supporter';
            const purposeLabel = item ? item.Item_name : 'General Orphanage Welfare Fund';
            const dateLabel = formatDate(don.Donation_Date);

            return `
                <div class="vh-donor-row">
                    <div class="vh-donor-info">
                        <strong>${esc(donorLabel)} &middot; <span style="color: #2f6145; font-weight: 700;">${esc(home.name)}</span></strong>
                        <span>${esc(purposeLabel)} &middot; ${esc(dateLabel)}</span>
                    </div>
                    <div class="vh-donor-amount">
                        <strong>${esc(formatRm(don.Amount))}</strong>
                        <span>${esc(don.Donation_Type || 'Monetary')}</span>
                    </div>
                </div>
            `;
        }).join('');
    }

    function classifyEvents() {
        const now = new Date();
        now.setHours(0, 0, 0, 0);

        const upcoming = [];
        const past = [];

        state.events.forEach(ev => {
            const status = String(ev.Status || 'Active');
            const start = ev.Start_At ? new Date(String(ev.Start_At).replace(' ', 'T')) : null;
            const isPastDate = start && !Number.isNaN(start.getTime()) && start < now;
            if (/completed|closed|ended|past/i.test(status) || isPastDate) {
                past.push(ev);
            } else {
                upcoming.push(ev);
            }
        });

        return { upcoming, past };
    }

    /* Adapted from Watermelon UI Expandable Event Card (MIT License) - https://ui.watermelon.sh/animated-components/expandable-event-card */
    const EVENT_COVER_GALLERY = [
        '/images/gallery/classroom-learning.jpg',
        '/images/gallery/arts-crafts.jpg',
        '/images/gallery/sports-futsal.jpg',
        '/images/gallery/shared-meals.jpg',
        '/images/gallery/farm-outing.jpg',
        '/images/gallery/campus-life.jpg'
    ];

    const eventModalState = {
        overlay: null,
        backdrop: null,
        dialog: null,
        sourceEl: null,
        openId: null,
        isClosing: false,
        previousBodyOverflow: ''
    };

    function prefersReducedMotion() {
        return typeof window.matchMedia === 'function'
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function parseEventDescriptionAndImage(rawDesc) {
        const raw = String(rawDesc || '');
        const match = raw.match(/\[IMAGE:([^\]]+)\]/);
        const imageUrl = match ? match[1].trim() : null;
        const text = raw.replace(/\s*\[IMAGE:[^\]]+\]/g, '').trim();
        return { text, imageUrl };
    }

    function getEventCoverImage(ev) {
        const parsed = parseEventDescriptionAndImage(ev?.Description);
        if (ev?.Image_Url) {
            return String(ev.Image_Url).trim();
        }
        if (parsed.imageUrl) {
            return parsed.imageUrl;
        }
        const text = `${ev?.Title || ''} ${ev?.Event_Type || ''} ${parsed.text || ''}`.toLowerCase();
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
        const idx = Math.abs(Number(ev?.Event_ID) || 0) % EVENT_COVER_GALLERY.length;
        return EVENT_COVER_GALLERY[idx];
    }

    function onEventModalKeyDown(event) {
        if (event.key === 'Escape' && eventModalState.overlay) {
            event.preventDefault();
            closeEventCardModal();
        }
    }

    function findEventCardById(evId) {
        if (evId === null || evId === undefined) return null;
        const cards = document.querySelectorAll('.vh-event-card[data-event-card-id]');
        for (const el of cards) {
            if (el.getAttribute('data-event-card-id') === String(evId)) {
                return el;
            }
        }
        return null;
    }

    function cleanupEventModalImmediate() {
        document.removeEventListener('keydown', onEventModalKeyDown);
        if (eventModalState.sourceEl) {
            eventModalState.sourceEl.classList.remove('is-expanding-source');
        }
        if (eventModalState.overlay && eventModalState.overlay.parentNode) {
            eventModalState.overlay.parentNode.removeChild(eventModalState.overlay);
        }
        document.body.style.overflow = eventModalState.previousBodyOverflow;
        eventModalState.overlay = null;
        eventModalState.backdrop = null;
        eventModalState.dialog = null;
        eventModalState.sourceEl = null;
        eventModalState.openId = null;
        eventModalState.isClosing = false;
    }

    function buildEventModalHtml(ev, isPast) {
        const evId = Number(ev.Event_ID);
        const regs = state.registrations.filter(r => Number(r.Event_Id) === evId).length;
        const cap = Number(ev.Capacity) || 0;
        const slotsText = cap > 0
            ? `${regs} / ${cap} volunteers joined`
            : `${regs} volunteers joined`;
        const coverSrc = getEventCoverImage(ev);
        const startText = formatDate(ev.Start_At);
        const endText = ev.End_At ? ` to ${formatDate(ev.End_At)}` : '';

        return `
            <button type="button" class="vh-event-modal-close" aria-label="Close event details">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
            <div class="vh-event-modal-cover">
                <img src="${esc(coverSrc)}" alt="${esc(ev.Title || 'Volunteer Event')}">
            </div>
            <div class="vh-event-modal-body">
                <div class="vh-event-modal-head">
                    <h3 id="vh-event-modal-title" class="vh-event-modal-title">${esc(ev.Title || 'Community Event')}</h3>
                    <div class="vh-event-modal-sub">${esc(ev.Event_Type || 'Volunteer Program')} · ${esc(startText)}</div>
                </div>
                <div class="vh-event-modal-content">
                    <p class="vh-event-modal-desc">${esc(parseEventDescriptionAndImage(ev.Description).text || 'Community volunteering and child support activity.')}</p>
                    <div class="vh-event-detail-list">
                        <div class="vh-event-detail-item">
                            <i class="fas fa-calendar-day" aria-hidden="true"></i>
                            <div>
                                <span class="vh-event-detail-label">Schedule</span>
                                <strong>${esc(startText)}${esc(endText)}</strong>
                            </div>
                        </div>
                        <div class="vh-event-detail-item">
                            <i class="fas fa-location-dot" aria-hidden="true"></i>
                            <div>
                                <span class="vh-event-detail-label">Location</span>
                                <strong>${esc(ev.Location || 'HopeHaven Campus')}</strong>
                            </div>
                        </div>
                        <div class="vh-event-detail-item">
                            <i class="fas fa-users" aria-hidden="true"></i>
                            <div>
                                <span class="vh-event-detail-label">Capacity</span>
                                <strong>${esc(slotsText)}</strong>
                            </div>
                        </div>
                        <div class="vh-event-detail-item">
                            <i class="fas fa-circle-check" aria-hidden="true"></i>
                            <div>
                                <span class="vh-event-detail-label">Status</span>
                                <strong>${esc(ev.Status || 'Active')}</strong>
                            </div>
                        </div>
                    </div>
                    <div class="vh-event-modal-actions">
                        <span class="vh-pill ${isPast ? 'is-past' : 'is-active'}">${esc(ev.Status || 'Active')}</span>
                        <a href="/register?event=${encodeURIComponent(String(evId))}" class="vh-btn-primary">
                            Join This Event <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>
        `;
    }

    function openEventCardModal(cardEl, ev, isPast) {
        if (!ev || eventModalState.isClosing) return;
        if (eventModalState.overlay) {
            cleanupEventModalImmediate();
        }

        const sourceRect = cardEl && typeof cardEl.getBoundingClientRect === 'function'
            ? cardEl.getBoundingClientRect()
            : null;

        const overlay = document.createElement('div');
        overlay.className = 'vh-event-overlay';

        const backdrop = document.createElement('div');
        backdrop.className = 'vh-event-backdrop';
        backdrop.addEventListener('click', () => closeEventCardModal());

        const dialog = document.createElement('div');
        dialog.className = 'vh-event-modal';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'vh-event-modal-title');
        dialog.innerHTML = buildEventModalHtml(ev, isPast);

        overlay.appendChild(backdrop);
        overlay.appendChild(dialog);

        eventModalState.previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.appendChild(overlay);

        if (cardEl) {
            cardEl.classList.add('is-expanding-source');
        }

        eventModalState.overlay = overlay;
        eventModalState.backdrop = backdrop;
        eventModalState.dialog = dialog;
        eventModalState.sourceEl = cardEl || null;
        eventModalState.openId = ev.Event_ID;
        eventModalState.isClosing = false;

        const closeBtn = dialog.querySelector('.vh-event-modal-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => closeEventCardModal());
        }
        document.addEventListener('keydown', onEventModalKeyDown);

        const targetRect = dialog.getBoundingClientRect();
        const contentEl = dialog.querySelector('.vh-event-modal-content');

        if (!prefersReducedMotion() && sourceRect && targetRect.width > 0 && targetRect.height > 0 && dialog.animate) {
            const dx = sourceRect.left - targetRect.left;
            const dy = sourceRect.top - targetRect.top;
            const sx = Math.max(0.15, sourceRect.width / targetRect.width);
            const sy = Math.max(0.15, sourceRect.height / targetRect.height);

            backdrop.animate(
                [{ opacity: 0 }, { opacity: 1 }],
                { duration: 240, easing: 'ease-out', fill: 'both' }
            );

            dialog.style.transformOrigin = 'top left';
            const morph = dialog.animate(
                [
                    { transform: `translate(${dx}px, ${dy}px) scale(${sx}, ${sy})` },
                    { transform: 'translate(0, 0) scale(1, 1)' }
                ],
                { duration: 380, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
            );
            morph.finished.then(() => {
                if (eventModalState.dialog === dialog) {
                    dialog.style.transformOrigin = '';
                }
            }, () => {});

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

    function closeEventCardModal() {
        if (!eventModalState.overlay || eventModalState.isClosing) return;

        const overlay = eventModalState.overlay;
        const backdrop = eventModalState.backdrop;
        const dialog = eventModalState.dialog;
        const sourceEl = findEventCardById(eventModalState.openId) || eventModalState.sourceEl;

        if (prefersReducedMotion() || !dialog || !dialog.animate) {
            cleanupEventModalImmediate();
            if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                sourceEl.focus({ preventScroll: true });
            }
            return;
        }

        eventModalState.isClosing = true;
        document.removeEventListener('keydown', onEventModalKeyDown);

        const contentEl = dialog.querySelector('.vh-event-modal-content');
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

        const finishClose = () => {
            if (sourceEl) {
                sourceEl.classList.remove('is-expanding-source');
            }
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
            document.body.style.overflow = eventModalState.previousBodyOverflow;
            eventModalState.overlay = null;
            eventModalState.backdrop = null;
            eventModalState.dialog = null;
            eventModalState.sourceEl = null;
            eventModalState.openId = null;
            eventModalState.isClosing = false;

            if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                sourceEl.focus({ preventScroll: true });
            }
        };

        const targetRect = sourceEl && document.body.contains(sourceEl)
            ? sourceEl.getBoundingClientRect()
            : null;
        const currentRect = dialog.getBoundingClientRect();

        if (targetRect && targetRect.width > 0 && targetRect.height > 0 && currentRect.width > 0 && currentRect.height > 0) {
            const dx = targetRect.left - currentRect.left;
            const dy = targetRect.top - currentRect.top;
            const sx = Math.max(0.15, targetRect.width / currentRect.width);
            const sy = Math.max(0.15, targetRect.height / currentRect.height);

            dialog.style.transformOrigin = 'top left';
            const reverseMorph = dialog.animate(
                [
                    { transform: 'translate(0, 0) scale(1, 1)', opacity: 1 },
                    { transform: `translate(${dx}px, ${dy}px) scale(${sx}, ${sy})`, opacity: 0.7 }
                ],
                { duration: 280, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
            );
            reverseMorph.finished.then(finishClose, finishClose);
            return;
        }

        const fadeOut = dialog.animate(
            [
                { opacity: 1, transform: 'scale(1)' },
                { opacity: 0, transform: 'scale(0.95)' }
            ],
            { duration: 200, easing: 'ease-in', fill: 'both' }
        );
        fadeOut.finished.then(finishClose, finishClose);
    }

    function renderUpcomingEvents() {
        const gridEl = document.getElementById('vh_upcoming_events_grid');
        if (!gridEl) return;

        const { upcoming, past } = classifyEvents();
        const historyTotal = past.length + state.attendances.length;

        const setText = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };
        setText('vh_kpi_upcoming_count', String(upcoming.length));
        setText('vh_kpi_history_count', String(historyTotal));
        setText('vh_hero_events', String(upcoming.length));

        const displayList = upcoming.length > 0 ? upcoming : state.events;
        if (displayList.length === 0) {
            gridEl.innerHTML = '<div class="vh-empty-box" style="grid-column: 1 / -1;">No upcoming volunteer events posted yet. Check back soon or register as a general volunteer!</div>';
            return;
        }

        const eventMap = new Map();

        gridEl.innerHTML = displayList.map(ev => {
            const evId = Number(ev.Event_ID);
            const regs = state.registrations.filter(r => Number(r.Event_Id) === evId).length;
            const cap = Number(ev.Capacity) || 0;
            const slotsText = cap > 0 ? `${regs} / ${cap} joined` : `${regs} joined`;
            const isPast = past.some(p => Number(p.Event_ID) === evId);
            const coverSrc = getEventCoverImage(ev);
            eventMap.set(String(evId), { ev, isPast });

            return `
                <article
                    class="vh-event-card"
                    data-event-card-id="${esc(evId)}"
                    role="button"
                    tabindex="0"
                    aria-label="Open details for ${esc(ev.Title || 'Volunteer Event')}"
                >
                    <div class="vh-event-cover">
                        <img src="${esc(coverSrc)}" alt="${esc(ev.Title || 'Volunteer Event')}" loading="lazy">
                        <div class="vh-event-cover-badge">
                            <span class="vh-pill is-type">${esc(ev.Event_Type || 'Volunteer Program')}</span>
                            <span class="vh-pill ${isPast ? 'is-past' : 'is-active'}">${esc(ev.Status || 'Active')}</span>
                        </div>
                    </div>
                    <div class="vh-event-body">
                        <h3>${esc(ev.Title || 'Community Event')}</h3>
                        <p class="vh-event-desc">${esc(parseEventDescriptionAndImage(ev.Description).text || 'Community volunteering and child support activity.')}</p>
                        <div class="vh-event-compact-foot">
                            <span><i class="fas fa-calendar-day" aria-hidden="true"></i> ${esc(formatDate(ev.Start_At))}</span>
                            <span>${esc(slotsText)}</span>
                        </div>
                    </div>
                </article>
            `;
        }).join('');

        gridEl.querySelectorAll('.vh-event-card[data-event-card-id]').forEach(cardEl => {
            const entry = eventMap.get(cardEl.getAttribute('data-event-card-id') || '');
            if (!entry) return;

            cardEl.addEventListener('click', () => {
                openEventCardModal(cardEl, entry.ev, entry.isPast);
            });

            cardEl.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    openEventCardModal(cardEl, entry.ev, entry.isPast);
                }
            });
        });
    }

    function buildHistoryRows() {
        const rows = [];
        const eventsById = new Map(state.events.map(e => [Number(e.Event_ID), e]));
        const volsById = new Map(state.volunteers.map(v => [Number(v.Volunteer_Id), v]));
        const { past } = classifyEvents();

        past.forEach(ev => {
            const regsCount = state.registrations.filter(r => Number(r.Event_Id) === Number(ev.Event_ID)).length;
            rows.push({
                kind: 'events',
                date: ev.Start_At || '',
                title: ev.Title || 'Community Event',
                detail: `${ev.Location || 'HopeHaven Campus'} · ${ev.Event_Type || 'Volunteer Program'}`,
                participant: `${regsCount} volunteer(s) registered`,
                status: ev.Status || 'Completed'
            });
        });

        state.attendances.forEach(att => {
            const ev = eventsById.get(Number(att.Event_Id));
            const vol = volsById.get(Number(att.Volunteer_Id));
            rows.push({
                kind: 'attendance',
                date: att.Attendance_Date || '',
                title: att.Activity || 'Volunteer Service Log',
                detail: ev ? `Event: ${ev.Title} (${ev.Location || 'Campus'})` : 'Campus Support Activity',
                participant: vol ? vol.Name : 'Volunteer Member',
                status: 'Completed'
            });
        });

        state.registrations.forEach(reg => {
            const ev = eventsById.get(Number(reg.Event_Id));
            const vol = volsById.get(Number(reg.Volunteer_Id));
            if (ev && /attended|completed/i.test(String(reg.Status || ''))) {
                rows.push({
                    kind: 'attendance',
                    date: reg.Registered_At || ev.Start_At || '',
                    title: ev.Title || 'Volunteer Event',
                    detail: `${ev.Location || 'HopeHaven Campus'} · Volunteer Participation`,
                    participant: vol ? vol.Name : 'Volunteer Member',
                    status: reg.Status || 'Attended'
                });
            }
        });

        rows.sort((a, b) => String(b.date).localeCompare(String(a.date)));
        return rows;
    }

    function renderEventHistory() {
        const wrapEl = document.getElementById('vh_history_container');
        if (!wrapEl) return;

        const allRows = buildHistoryRows();
        const query = state.historyQuery.trim().toLowerCase();

        const filtered = allRows.filter(row => {
            const matchesTab = state.historyTab === 'all' || row.kind === state.historyTab;
            const matchesQuery = !query ||
                row.title.toLowerCase().includes(query) ||
                row.detail.toLowerCase().includes(query) ||
                row.participant.toLowerCase().includes(query) ||
                row.status.toLowerCase().includes(query);
            return matchesTab && matchesQuery;
        });

        if (filtered.length === 0) {
            wrapEl.innerHTML = '<div class="vh-empty-box">No matching event history records found.</div>';
            return;
        }

        wrapEl.innerHTML = `
            <div class="vh-table-wrap">
                <table class="vh-history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Event / Activity</th>
                            <th>Volunteer / Participation</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${filtered.map(row => `
                            <tr>
                                <td>${esc(formatDate(row.date))}</td>
                                <td>
                                    <strong>${esc(row.title)}</strong>
                                    <div style="font-size: 12px; color: #637367; margin-top: 2px;">${esc(row.detail)}</div>
                                </td>
                                <td>${esc(row.participant)}</td>
                                <td><span class="vh-pill ${/completed|attended/i.test(row.status) ? 'is-active' : 'is-past'}">${esc(row.status)}</span></td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        `;
    }

    function bindInteractions() {
        document.querySelectorAll('#vh_state_tabs .vh-state-tab').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('#vh_state_tabs .vh-state-tab').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                state.activeRegion = btn.dataset.region || 'all';
                renderNearbyOrphanages();
            });
        });

        const locateBtn = document.getElementById('vh_btn_locate');
        const mapStatus = document.getElementById('vh_map_status_text');
        if (locateBtn) {
            locateBtn.addEventListener('click', () => {
                if (!navigator.geolocation) {
                    if (mapStatus) mapStatus.textContent = 'Browser location is unavailable. Choose a state filter instead.';
                    return;
                }
                locateBtn.disabled = true;
                locateBtn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Locating...';
                navigator.geolocation.getCurrentPosition(
                    pos => {
                        state.userLocation = { lat: pos.coords.latitude, lng: pos.coords.longitude };
                        state.activeRegion = 'all';
                        document.querySelectorAll('#vh_state_tabs .vh-state-tab').forEach(b => {
                            b.classList.toggle('active', b.dataset.region === 'all');
                        });
                        const sorted = computeNearbyList();
                        if (sorted[0]) state.selectedHomeId = sorted[0].id;
                        renderNearbyOrphanages();
                        if (mapStatus && sorted[0]) {
                            mapStatus.textContent = `Sorted by distance from your location. Closest home: ${sorted[0].name} (${sorted[0].distanceKm.toFixed(1)} km).`;
                        }
                        locateBtn.disabled = false;
                        locateBtn.innerHTML = '<i class="fas fa-crosshairs" aria-hidden="true"></i> Locate Near Me';
                    },
                    () => {
                        if (mapStatus) mapStatus.textContent = 'Could not read your GPS position. Pick a state below to browse homes.';
                        locateBtn.disabled = false;
                        locateBtn.innerHTML = '<i class="fas fa-crosshairs" aria-hidden="true"></i> Locate Near Me';
                    },
                    { timeout: 10000 }
                );
            });
        }

        document.querySelectorAll('#vh_history_tabs .vh-history-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('#vh_history_tabs .vh-history-tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                state.historyTab = tab.dataset.historyTab || 'all';
                renderEventHistory();
            });
        });

        const historySearch = document.getElementById('vh_history_search');
        if (historySearch) {
            historySearch.addEventListener('input', () => {
                state.historyQuery = historySearch.value;
                renderEventHistory();
            });
        }

        const donorFilter = document.getElementById('vh_donor_filter');
        if (donorFilter) {
            donorFilter.addEventListener('change', () => {
                state.selectedDonorId = donorFilter.value || 'all';
                renderDonationStats();
            });
        }

        const yearSelect = document.getElementById('vh_donation_year_select');
        if (yearSelect) {
            yearSelect.addEventListener('change', () => {
                state.selectedYear = yearSelect.value;
                renderDonationStats();
            });
        }
    }

    async function loadLiveData() {
        try {
            const [staffRes, donationRes, welfareRes] = await Promise.all([
                fetch('/staff-volunteer-data', { headers: { Accept: 'application/json' }, cache: 'no-store' }),
                fetch('/donation-data', { headers: { Accept: 'application/json' }, cache: 'no-store' }),
                fetch('/welfare-data', { headers: { Accept: 'application/json' }, cache: 'no-store' }).catch(() => null)
            ]);

            if (staffRes && staffRes.ok) {
                const staffJson = await staffRes.json();
                state.events = Array.isArray(staffJson.event) ? staffJson.event : [];
                state.registrations = Array.isArray(staffJson['event-registration']) ? staffJson['event-registration'] : [];
                state.attendances = Array.isArray(staffJson['volunteer-attendance']) ? staffJson['volunteer-attendance'] : [];
                state.volunteers = Array.isArray(staffJson.volunteer) ? staffJson.volunteer : [];
            }

            if (donationRes && donationRes.ok) {
                const donJson = await donationRes.json();
                state.donors = Array.isArray(donJson.donor) ? donJson.donor : [];
                state.donations = Array.isArray(donJson.donation) ? donJson.donation : [];
                state.donationItems = Array.isArray(donJson['donation-item']) ? donJson['donation-item'] : [];
                state.donationAllocations = Array.isArray(donJson['donation-allocation']) ? donJson['donation-allocation'] : [];
                state.receipts = Array.isArray(donJson['donation-receipt']) ? donJson['donation-receipt'] : [];
            }

            if (welfareRes && welfareRes.ok) {
                const welfareJson = await welfareRes.json();
                state.orphanages = Array.isArray(welfareJson.orphanage) ? welfareJson.orphanage : [];
            }
        } catch (_) {
            // Keep graceful empty state if API requests fail
        }

        renderNearbyOrphanages();
        populateDonationFilters();
        renderDonationStats();
        renderUpcomingEvents();
        renderEventHistory();
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindInteractions();
        renderNearbyOrphanages();
        loadLiveData();
        window.addEventListener('storage', event => {
            if (event.key === 'hopehaven_mysql_sync_ts') loadLiveData();
        });
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') loadLiveData();
        });
    });
})();
