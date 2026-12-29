(() => {
    'use strict';

    const pageEl = document.getElementById('audit_logs_page');
    if (!pageEl) return;

    const PAGE_SIZE = 25;
    let allEvents = [];
    let filteredEvents = [];
    let currentPage = 1;
    let selectedEventId = null;

    const esc = (v) => window.HopeHavenSync
        ? window.HopeHavenSync.escape(v)
        : String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const setText = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    };

    const toast = (msg, ok = true) => {
        if (typeof window.showPortalToast === 'function') {
            window.showPortalToast(msg, ok, ok ? 'Audit Logs' : 'Audit Log Notice');
        }
    };

    function formatTs(raw) {
        if (!raw) return '—';
        return String(raw).replace('T', ' ').replace(/\.\d+(\+\d+)?$/, '').slice(0, 19);
    }

    function relativeTime(raw) {
        const ms = Date.parse(raw);
        if (Number.isNaN(ms)) return '';
        const diffSec = Math.round((Date.now() - ms) / 1000);
        if (diffSec < 60) return `${Math.max(0, diffSec)}s ago`;
        const diffMin = Math.round(diffSec / 60);
        if (diffMin < 60) return `${diffMin}m ago`;
        const diffHr = Math.round(diffMin / 60);
        if (diffHr < 24) return `${diffHr}h ago`;
        const diffDay = Math.round(diffHr / 24);
        return `${diffDay}d ago`;
    }

    function actionBadgeClass(action, status) {
        const a = String(action || '').toUpperCase();
        if (status === 'Failed' || status === 'Denied' || a === 'LOCKED') return 'mo-badge mo-badge-failed';
        if (a === 'LOGIN') return 'mo-badge mo-badge-auth';
        if (a === 'CREATED') return 'mo-badge mo-badge-insert';
        if (a === 'UPDATED') return 'mo-badge mo-badge-update';
        if (a === 'DELETED') return 'mo-badge mo-badge-delete';
        return 'mo-badge';
    }

    function statusClass(status) {
        if (status === 'Failed' || status === 'Denied') return 'mo-outcome is-failed';
        return 'mo-outcome is-success';
    }

    function moduleBaseName(ev) {
        return String(ev.module_target || ev.resource || 'System').replace(/\s+#\d+$/, '').trim();
    }

    function populateResourceFilter(events) {
        const select = document.getElementById('mo_resource_filter');
        if (!select) return;
        const current = select.value;
        const unique = Array.from(new Set(events.map(moduleBaseName).filter(Boolean))).sort();
        select.innerHTML = '<option value="all">All Modules</option>' +
            unique.map((r) => `<option value="${esc(r)}">${esc(r)}</option>`).join('');
        if (unique.includes(current)) {
            select.value = current;
        }
    }

    function applyFilters() {
        const q = (document.getElementById('mo_search_input')?.value || '').trim().toLowerCase();
        const action = document.getElementById('mo_action_filter')?.value || 'all';
        const moduleName = document.getElementById('mo_resource_filter')?.value || 'all';
        const status = document.getElementById('mo_outcome_filter')?.value || 'all';
        const range = document.getElementById('mo_range_filter')?.value || 'all';
        const fromDate = document.getElementById('mo_date_from')?.value || '';
        const toDate = document.getElementById('mo_date_to')?.value || '';

        const nowMs = Date.now();
        let minMs = null;
        if (range === '24h') minMs = nowMs - 24 * 3600 * 1000;
        else if (range === '7d') minMs = nowMs - 7 * 24 * 3600 * 1000;
        else if (range === '30d') minMs = nowMs - 30 * 24 * 3600 * 1000;

        filteredEvents = allEvents.filter((ev) => {
            if (action !== 'all' && ev.action !== action) return false;
            if (moduleName !== 'all' && moduleBaseName(ev) !== moduleName) return false;
            if (status !== 'all' && ev.status !== status) return false;

            const tsStr = formatTs(ev.timestamp);
            const datePart = tsStr.slice(0, 10);
            if (fromDate && datePart < fromDate) return false;
            if (toDate && datePart > toDate) return false;

            if (minMs !== null) {
                const parsed = Date.parse(ev.timestamp);
                if (!Number.isNaN(parsed) && parsed < minMs) return false;
            }

            if (q) {
                const haystack = [
                    ev.id,
                    ev.actor,
                    ev.actor_sub,
                    ev.action,
                    ev.raw_operation,
                    ev.module_target,
                    ev.description,
                    ev.status,
                    ev.client_ip,
                    ev.source,
                    ev.old_data ? JSON.stringify(ev.old_data) : '',
                    ev.new_data ? JSON.stringify(ev.new_data) : '',
                ].join(' ').toLowerCase();
                if (!haystack.includes(q)) return false;
            }

            return true;
        });

        currentPage = 1;
        renderMetrics();
        renderTable();
    }

    function renderMetrics() {
        setText('mo_stat_total', filteredEvents.length);
        setText('mo_stat_auth', filteredEvents.filter((e) => e.action === 'LOGIN' || e.action === 'LOCKED').length);
        setText('mo_stat_mutations', filteredEvents.filter((e) => ['CREATED', 'UPDATED', 'DELETED'].includes(e.action)).length);
        setText('mo_stat_failed', filteredEvents.filter((e) => e.status === 'Failed' || e.status === 'Denied').length);
    }

    function renderTable() {
        const tbody = document.getElementById('mo_audit_tbody');
        if (!tbody) return;

        const totalPages = Math.max(1, Math.ceil(filteredEvents.length / PAGE_SIZE));
        if (currentPage > totalPages) currentPage = totalPages;

        const start = (currentPage - 1) * PAGE_SIZE;
        const pageItems = filteredEvents.slice(start, start + PAGE_SIZE);

        if (pageItems.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7">
                        <div class="mo-empty">
                            <i class="fas fa-shield-halved" aria-hidden="true"></i>
                            <div style="font-weight:600;color:#18181b;margin-bottom:4px;">No audit events match your current filters</div>
                            <div style="font-size:12px;margin-bottom:12px;">Try widening the date range or clearing active filters.</div>
                            <button type="button" class="mo-btn" id="mo_empty_reset_btn">Clear filters</button>
                        </div>
                    </td>
                </tr>
            `;
            document.getElementById('mo_empty_reset_btn')?.addEventListener('click', resetFilters);
        } else {
            tbody.innerHTML = pageItems.map((ev) => {
                const rel = relativeTime(ev.timestamp);
                return `
                    <tr data-event-id="${esc(ev.id)}" class="${ev.id === selectedEventId ? 'is-selected' : ''}" title="Click to inspect full event payload">
                        <td class="mo-mono" title="${esc(rel)}">
                            <div>${esc(formatTs(ev.timestamp))}</div>
                            ${rel ? `<div class="mo-muted" style="font-size:10px;">${esc(rel)}</div>` : ''}
                        </td>
                        <td>
                            <div style="font-weight:600;color:#18181b;">${esc(ev.actor)}</div>
                            ${ev.actor_sub ? `<div class="mo-mono mo-muted" style="font-size:10.5px;">${esc(ev.actor_sub)}</div>` : ''}
                        </td>
                        <td><span class="${actionBadgeClass(ev.action, ev.status)}">${esc(ev.action)}</span></td>
                        <td class="mo-mono">${esc(ev.module_target || ev.resource)}</td>
                        <td style="font-weight:500;color:#18181b;">${esc(ev.description || ev.action)}</td>
                        <td>
                            <span class="${statusClass(ev.status)}">
                                <span class="mo-outcome-dot" aria-hidden="true"></span>
                                ${esc(ev.status)}
                            </span>
                        </td>
                        <td class="mo-mono mo-muted">${esc(ev.client_ip)}</td>
                    </tr>
                `;
            }).join('');
        }

        const shownEnd = Math.min(start + PAGE_SIZE, filteredEvents.length);
        const shownStart = filteredEvents.length === 0 ? 0 : start + 1;
        setText('mo_summary_text', `Showing ${shownStart}–${shownEnd} of ${filteredEvents.length} filtered events (${allEvents.length} total loaded)`);
        setText('mo_page_label', `Page ${currentPage} / ${totalPages}`);

        const prevBtn = document.getElementById('mo_prev_btn');
        const nextBtn = document.getElementById('mo_next_btn');
        if (prevBtn) prevBtn.disabled = currentPage <= 1;
        if (nextBtn) nextBtn.disabled = currentPage >= totalPages;
    }

    function openDrawer(eventId) {
        const ev = allEvents.find((e) => e.id === eventId);
        if (!ev) return;

        selectedEventId = ev.id;
        renderTable();

        setText('mo_drawer_id', `${ev.id} · ${ev.source.toUpperCase()} · ${ev.action}`);
        setText('mo_drawer_title', ev.description || `${ev.action} · ${ev.module_target}`);

        const body = document.getElementById('mo_drawer_body');
        if (body) {
            const oldJson = ev.old_data ? JSON.stringify(ev.old_data, null, 2) : null;
            const newJson = ev.new_data ? JSON.stringify(ev.new_data, null, 2) : null;

            body.innerHTML = `
                <div class="mo-kv-grid">
                    <div class="mo-kv"><div class="mo-kv-label">Date &amp; Time</div><div class="mo-kv-val">${esc(formatTs(ev.timestamp))} (${esc(relativeTime(ev.timestamp) || 'saved')})</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">Status</div><div class="mo-kv-val">${esc(ev.status)}</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">User</div><div class="mo-kv-val">${esc(ev.actor)}</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">IP Address</div><div class="mo-kv-val">${esc(ev.client_ip)}</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">Action</div><div class="mo-kv-val">${esc(ev.action)}</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">Section</div><div class="mo-kv-val">${esc(ev.module_target)}</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">Database</div><div class="mo-kv-val">${esc(ev.source)}</div></div>
                    <div class="mo-kv"><div class="mo-kv-label">Protection</div><div class="mo-kv-val">Read-Only (Protected)</div></div>
                </div>
                ${oldJson ? `
                    <div class="mo-json-block">
                        <div class="mo-json-head"><span>Previous Details</span></div>
                        <pre class="mo-json-pre">${esc(oldJson)}</pre>
                    </div>
                ` : ''}
                ${newJson ? `
                    <div class="mo-json-block">
                        <div class="mo-json-head">
                            <span>Updated Details</span>
                            <button type="button" class="mo-inspect-btn" id="mo_copy_json_btn">Copy Details</button>
                        </div>
                        <pre class="mo-json-pre">${esc(newJson)}</pre>
                    </div>
                ` : `
                    <div class="mo-json-block">
                        <div class="mo-json-head"><span>Extra Details</span></div>
                        <pre class="mo-json-pre">No extra details saved for this activity.</pre>
                    </div>
                `}
            `;

            document.getElementById('mo_copy_json_btn')?.addEventListener('click', () => {
                if (navigator.clipboard && newJson) {
                    navigator.clipboard.writeText(newJson).then(() => toast('Event JSON copied to clipboard.', true));
                }
            });
        }

        document.getElementById('mo_drawer_backdrop')?.classList.add('is-open');
        const drawer = document.getElementById('mo_event_drawer');
        if (drawer) {
            drawer.classList.add('is-open');
            drawer.setAttribute('aria-hidden', 'false');
        }
    }

    function closeDrawer() {
        selectedEventId = null;
        document.getElementById('mo_drawer_backdrop')?.classList.remove('is-open');
        const drawer = document.getElementById('mo_event_drawer');
        if (drawer) {
            drawer.classList.remove('is-open');
            drawer.setAttribute('aria-hidden', 'true');
        }
        renderTable();
    }

    function resetFilters() {
        ['mo_search_input', 'mo_date_from', 'mo_date_to'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        ['mo_action_filter', 'mo_resource_filter', 'mo_outcome_filter', 'mo_range_filter'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.value = 'all';
        });
        applyFilters();
    }

    function exportCsv() {
        const btn = document.getElementById('mo_export_btn');
        const lbl = document.getElementById('mo_export_label');
        if (!filteredEvents.length) {
            toast('No audit events available to export.', false);
            return;
        }

        if (btn) btn.disabled = true;
        if (lbl) lbl.textContent = 'Exporting…';

        const cell = (v) => '"' + String(v ?? '').replace(/^[=+@-]/, "'$&").replaceAll('"', '""') + '"';
        const rows = [
            ['Event ID', 'Timestamp', 'User (Actor)', 'Action / Event', 'Module / Target', 'Description', 'Status', 'IP / Device'],
            ...filteredEvents.map((e) => [e.id, formatTs(e.timestamp), e.actor, e.action, e.module_target, e.description, e.status, e.client_ip]),
        ];

        const blob = new Blob(['\ufeff' + rows.map((r) => r.map(cell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `iowrms-audit-logs-${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();

        window.setTimeout(() => {
            URL.revokeObjectURL(url);
            if (btn) btn.disabled = false;
            if (lbl) lbl.textContent = 'Export CSV';
            toast(`Exported ${filteredEvents.length} audit log events to CSV.`, true);
        }, 400);
    }

    async function loadAuditLogs() {
        const tbody = document.getElementById('mo_audit_tbody');
        if (tbody && allEvents.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7"><div class="mo-empty">Loading activity history…</div></td></tr>';
        }

        try {
            const res = await fetch('/audit-logs/data?limit=300', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const payload = await res.json();

            allEvents = Array.isArray(payload.events) ? payload.events : [];

            const pgPill = document.getElementById('mo_src_pgsql');
            if (pgPill) {
                const ok = Boolean(payload.sources?.pgsql);
                pgPill.classList.toggle('is-online', ok);
                pgPill.innerHTML = `<i class="fas fa-database" aria-hidden="true"></i> PostgreSQL: ${ok ? 'Connected' : 'Offline'}`;
            }
            const sqlPill = document.getElementById('mo_src_sqlsrv');
            if (sqlPill) {
                const ok = Boolean(payload.sources?.sqlsrv);
                sqlPill.classList.toggle('is-online', ok);
                sqlPill.innerHTML = `<i class="fas fa-server" aria-hidden="true"></i> SQL Server: ${ok ? 'Connected' : 'Offline'}`;
            }

            populateResourceFilter(allEvents);
            applyFilters();
        } catch (err) {
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="7"><div class="mo-empty">Could not load audit logs (${esc(err.message)}).</div></td></tr>`;
            }
        }
    }

    document.getElementById('mo_search_input')?.addEventListener('input', applyFilters);
    ['mo_action_filter', 'mo_resource_filter', 'mo_outcome_filter', 'mo_range_filter', 'mo_date_from', 'mo_date_to'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', applyFilters);
    });
    document.getElementById('mo_reset_btn')?.addEventListener('click', resetFilters);
    document.getElementById('mo_refresh_btn')?.addEventListener('click', () => {
        loadAuditLogs().then(() => toast('Audit logs refreshed.', true));
    });
    document.getElementById('mo_export_btn')?.addEventListener('click', exportCsv);
    document.getElementById('mo_prev_btn')?.addEventListener('click', () => {
        if (currentPage > 1) { currentPage--; renderTable(); }
    });
    document.getElementById('mo_next_btn')?.addEventListener('click', () => {
        currentPage++; renderTable();
    });

    document.getElementById('mo_audit_tbody')?.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;
        const row = target.closest('tr[data-event-id]');
        if (row) {
            openDrawer(row.getAttribute('data-event-id'));
        }
    });

    document.getElementById('mo_drawer_close')?.addEventListener('click', closeDrawer);
    document.getElementById('mo_drawer_backdrop')?.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeDrawer();
    });

    loadAuditLogs();
})();
