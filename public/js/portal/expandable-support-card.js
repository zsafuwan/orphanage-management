/* Adapted from Watermelon UI Expandable Profile Card (MIT License) - https://ui.watermelon.sh/animated-components/expandable-profile-card */
(() => {
    'use strict';

    const reducedMotion = () => typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;
    const esc = value => {
        if (window.HopeHavenSync && typeof window.HopeHavenSync.escape === 'function') {
            return window.HopeHavenSync.escape(value);
        }
        return String(value ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[ch]));
    };

    const state = {
        overlay: null,
        backdrop: null,
        dialog: null,
        sourceEl: null,
        openId: null,
        options: {},
        isClosing: false,
        previousBodyOverflow: ''
    };

    function getStatusBadgeHtml(status) {
        if (status === 'Pending Director Approval') {
            return '<span class="req-status-pill status-pending-admin"><i class="fas fa-hourglass-half" aria-hidden="true"></i> Pending Director Review</span>';
        }
        if (status === 'Pending Admin Approval') {
            return '<span class="req-status-pill status-forwarded-admin"><i class="fas fa-paper-plane" aria-hidden="true"></i> Sent to Admin</span>';
        }
        if (status === 'Approved') {
            return '<span class="req-status-pill status-approved-admin"><i class="fas fa-check-circle" aria-hidden="true"></i> Approved by Admin</span>';
        }
        if (status === 'Rejected by Director') {
            return '<span class="req-status-pill status-rejected-admin"><i class="fas fa-ban" aria-hidden="true"></i> Rejected by Director</span>';
        }
        return '<span class="req-status-pill status-rejected-admin"><i class="fas fa-times-circle" aria-hidden="true"></i> Rejected by Admin</span>';
    }

    function buildDialogHtml(request, options) {
        const isDirectorPending = options?.role === 'director' && request.status === 'Pending Director Approval';
        const lineItems = Array.isArray(request.lineItems) ? request.lineItems : [];
        const totalCost = Number(request.cost || 0).toFixed(2);

        const itemsHtml = lineItems.length > 0
            ? `<ul class="support-expand-items">
                ${lineItems.map(li => `
                    <li>
                        <span>${esc(li.item)}</span>
                        <strong>RM ${Number(li.cost || 0).toFixed(2)}</strong>
                    </li>
                `).join('')}
               </ul>
               <div class="support-expand-items-total">
                   <span>Total Requested Budget</span>
                   <strong>RM ${totalCost}</strong>
               </div>`
            : '<p class="support-expand-empty">No itemized expense lines recorded.</p>';

        let decisionsHtml = '';
        if (request.directorDecision) {
            const dd = request.directorDecision;
            const isDirRejected = dd.decision === 'Rejected' || request.status === 'Rejected by Director';
            decisionsHtml += `
                <div class="support-expand-decision-box ${isDirRejected ? 'is-rejected' : 'is-director-ok'}">
                    <div class="decision-head">
                        <strong><i class="fas ${isDirRejected ? 'fa-ban' : 'fa-user-check'}" aria-hidden="true"></i> Director Review (${isDirRejected ? 'Rejected' : 'Approved & Sent to Admin'})</strong>
                        <span>${esc(dd.decisionDate || '')}</span>
                    </div>
                    <div class="decision-actor">Reviewed by: ${esc(dd.reviewedBy || 'Sister Sarah (Orphanage Director)')}</div>
                    <p class="decision-remarks">"${esc(dd.remarks || '')}"</p>
                </div>
            `;
        } else if (request.status === 'Pending Director Approval') {
            decisionsHtml += `
                <div class="support-expand-decision-box is-pending">
                    <div class="decision-head">
                        <strong><i class="fas fa-hourglass-half" aria-hidden="true"></i> Stage 1: Pending Director Review</strong>
                        <span>Awaiting Action</span>
                    </div>
                    <p class="decision-remarks">Registered by staff. Awaiting Director approval before forwarding to Admin.</p>
                </div>
            `;
        }

        if (request.adminDecision && (request.status === 'Approved' || request.status === 'Rejected by Admin' || request.status === 'Rejected')) {
            const ad = request.adminDecision;
            const isAdminApproved = request.status === 'Approved';
            decisionsHtml += `
                <div class="support-expand-decision-box ${isAdminApproved ? 'is-approved' : 'is-rejected'}">
                    <div class="decision-head">
                        <strong><i class="fas ${isAdminApproved ? 'fa-stamp' : 'fa-times-circle'}" aria-hidden="true"></i> Admin Decision: ${isAdminApproved ? 'Approved' : 'Rejected'}</strong>
                        <span>${esc(ad.decisionDate || '')}</span>
                    </div>
                    <div class="decision-actor">Decided by: ${esc(ad.approvedBy || 'Sister Grace (Orphanage Admin)')}${ad.disbursementRef ? ` &middot; Ref: ${esc(ad.disbursementRef)}` : ''}</div>
                    ${isAdminApproved && ad.fundingSource ? `<div class="decision-fund">Funding Allocated: <strong>${esc(ad.fundingSource)}</strong></div>` : ''}
                    <p class="decision-remarks">"${esc(ad.remarks || '')}"</p>
                </div>
            `;
        } else if (request.status === 'Pending Admin Approval') {
            decisionsHtml += `
                <div class="support-expand-decision-box is-forwarded">
                    <div class="decision-head">
                        <strong><i class="fas fa-paper-plane" aria-hidden="true"></i> Stage 2: Pending Admin Decision</strong>
                        <span>Forwarded to Admin</span>
                    </div>
                    <p class="decision-remarks">Approved by Director and queued for final Admin approval or rejection.</p>
                </div>
            `;
        }

        const directorActionsHtml = isDirectorPending
            ? `<div class="support-expand-director-actions">
                <button type="button" class="btn-primary btn-sm" data-expand-action="director-approve" style="background: #2f6145; border-color: #2f6145;">
                    <i class="fas fa-paper-plane" aria-hidden="true"></i> Approve & Send to Admin
                </button>
                <button type="button" class="btn-outline btn-sm" data-expand-action="director-reject" style="color: #dc2626; border-color: #dc2626;">
                    <i class="fas fa-times" aria-hidden="true"></i> Reject
                </button>
               </div>`
            : '';

        return `
            <button type="button" class="support-expand-close" aria-label="Close request details">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18"></path>
                    <path d="m6 6 12 12"></path>
                </svg>
            </button>
            <div class="support-expand-summary">
                <div class="support-expand-badges">
                    <span class="support-card-id">${esc(request.id)}</span>
                    ${getStatusBadgeHtml(request.status)}
                </div>
                <div class="support-expand-urgency ${request.urgency === 'Emergency' ? 'is-emergency' : ''}">
                    <i class="fas ${request.urgency === 'Emergency' ? 'fa-bolt' : 'fa-clock'}" aria-hidden="true"></i>
                    ${esc(request.urgency || 'Standard')} urgency
                </div>
                <h3 id="support-expand-title">${esc(request.title)}</h3>
                <div class="support-expand-amount-box">
                    <span>Requested Amount</span>
                    <strong>RM ${totalCost}</strong>
                </div>
                <dl class="support-expand-meta-list">
                    <div>
                        <dt>Beneficiary Child</dt>
                        <dd>${esc(request.beneficiaryName)} <span>${esc(request.beneficiaryId)}</span></dd>
                    </div>
                    <div>
                        <dt>Category</dt>
                        <dd>${esc(request.category)}</dd>
                    </div>
                    <div>
                        <dt>Orphanage / Dorm</dt>
                        <dd>${esc(request.dorm)}</dd>
                    </div>
                    <div>
                        <dt>Submitted By</dt>
                        <dd>${esc(request.requestedBy)}</dd>
                    </div>
                    <div>
                        <dt>Requested Date</dt>
                        <dd>${esc(request.requestedDate)}</dd>
                    </div>
                </dl>
                ${directorActionsHtml}
            </div>
            <div class="support-expand-details">
                <section class="support-expand-section">
                    <h4>Reason / Staff Justification</h4>
                    <p class="support-expand-reason">${esc(request.justification || 'No justification provided.')}</p>
                </section>
                <section class="support-expand-section">
                    <h4>Itemized Expense Breakdown</h4>
                    ${itemsHtml}
                </section>
                <section class="support-expand-section">
                    <h4>Approval Status &amp; Decisions</h4>
                    ${decisionsHtml}
                </section>
            </div>
        `;
    }

    function wireDialogEvents(request, options) {
        if (!state.dialog) return;

        const closeBtn = state.dialog.querySelector('.support-expand-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => close());
        }

        const approveBtn = state.dialog.querySelector('[data-expand-action="director-approve"]');
        if (approveBtn) {
            approveBtn.addEventListener('click', () => {
                const reqId = request.id;
                const cb = options?.onDirectorApprove;
                cleanupImmediate();
                if (typeof cb === 'function') cb(reqId);
            });
        }

        const rejectBtn = state.dialog.querySelector('[data-expand-action="director-reject"]');
        if (rejectBtn) {
            rejectBtn.addEventListener('click', () => {
                const reqId = request.id;
                const cb = options?.onDirectorReject;
                cleanupImmediate();
                if (typeof cb === 'function') cb(reqId);
            });
        }
    }

    function onKeyDown(event) {
        if (event.key === 'Escape' && state.overlay) {
            event.preventDefault();
            close();
        }
    }

    function cleanupImmediate() {
        document.removeEventListener('keydown', onKeyDown);
        if (state.sourceEl) {
            state.sourceEl.classList.remove('is-expanding-source');
        }
        if (state.overlay && state.overlay.parentNode) {
            state.overlay.parentNode.removeChild(state.overlay);
        }
        document.body.style.overflow = state.previousBodyOverflow;
        state.overlay = null;
        state.backdrop = null;
        state.dialog = null;
        state.sourceEl = null;
        state.openId = null;
        state.isClosing = false;
    }

    function findCompactCardById(id) {
        if (!id) return null;
        const cards = document.querySelectorAll('.support-compact-card[data-support-card-id]');
        for (const el of cards) {
            if (el.getAttribute('data-support-card-id') === id) {
                return el;
            }
        }
        return null;
    }

    function open(cardEl, request, options = {}) {
        if (!request || state.isClosing) return;
        if (state.overlay) {
            cleanupImmediate();
        }

        const sourceRect = cardEl && typeof cardEl.getBoundingClientRect === 'function'
            ? cardEl.getBoundingClientRect()
            : null;

        const overlay = document.createElement('div');
        overlay.className = 'support-expand-overlay';

        const backdrop = document.createElement('div');
        backdrop.className = 'support-expand-backdrop';
        backdrop.addEventListener('click', () => close());

        const dialog = document.createElement('div');
        dialog.className = 'support-expand-dialog';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'support-expand-title');
        dialog.innerHTML = buildDialogHtml(request, options);

        overlay.appendChild(backdrop);
        overlay.appendChild(dialog);

        state.previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.appendChild(overlay);

        if (cardEl) {
            cardEl.classList.add('is-expanding-source');
        }

        state.overlay = overlay;
        state.backdrop = backdrop;
        state.dialog = dialog;
        state.sourceEl = cardEl || null;
        state.openId = request.id;
        state.options = options;
        state.isClosing = false;

        wireDialogEvents(request, options);
        document.addEventListener('keydown', onKeyDown);

        const targetRect = dialog.getBoundingClientRect();
        const detailsEl = dialog.querySelector('.support-expand-details');

        if (!reducedMotion() && sourceRect && targetRect.width > 0 && targetRect.height > 0 && dialog.animate) {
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
                if (state.dialog === dialog) {
                    dialog.style.transformOrigin = '';
                }
            }, () => {});

            if (detailsEl && detailsEl.animate) {
                detailsEl.animate(
                    [
                        { opacity: 0, transform: 'translateX(20px)' },
                        { opacity: 1, transform: 'translateX(0)' }
                    ],
                    { duration: 280, delay: 150, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
                );
            }
        }

        const closeBtn = dialog.querySelector('.support-expand-close');
        if (closeBtn) {
            closeBtn.focus({ preventScroll: true });
        }
    }

    function close() {
        if (!state.overlay || state.isClosing) return;

        const overlay = state.overlay;
        const backdrop = state.backdrop;
        const dialog = state.dialog;
        const sourceEl = findCompactCardById(state.openId) || state.sourceEl;

        if (reducedMotion() || !dialog || !dialog.animate) {
            cleanupImmediate();
            if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                sourceEl.focus({ preventScroll: true });
            }
            return;
        }

        state.isClosing = true;
        document.removeEventListener('keydown', onKeyDown);

        const detailsEl = dialog.querySelector('.support-expand-details');
        if (detailsEl && detailsEl.animate) {
            detailsEl.animate(
                [
                    { opacity: 1, transform: 'translateX(0)' },
                    { opacity: 0, transform: 'translateX(10px)' }
                ],
                { duration: 140, easing: 'ease-in', fill: 'both' }
            );
        }

        if (backdrop && backdrop.animate) {
            backdrop.animate(
                [{ opacity: 1 }, { opacity: 0 }],
                { duration: 260, easing: 'ease-in', fill: 'both' }
            );
        }

        const finishClose = () => {
            if (sourceEl) {
                sourceEl.classList.remove('is-expanding-source');
            }
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
            document.body.style.overflow = state.previousBodyOverflow;
            state.overlay = null;
            state.backdrop = null;
            state.dialog = null;
            state.sourceEl = null;
            state.openId = null;
            state.isClosing = false;
            if (sourceEl && typeof sourceEl.focus === 'function' && document.body.contains(sourceEl)) {
                sourceEl.focus({ preventScroll: true });
            }
        };

        const sourceRect = sourceEl && document.body.contains(sourceEl)
            ? sourceEl.getBoundingClientRect()
            : null;
        const targetRect = dialog.getBoundingClientRect();

        if (sourceRect && sourceRect.width > 0 && targetRect.width > 0 && targetRect.height > 0) {
            const dx = sourceRect.left - targetRect.left;
            const dy = sourceRect.top - targetRect.top;
            const sx = Math.max(0.15, sourceRect.width / targetRect.width);
            const sy = Math.max(0.15, sourceRect.height / targetRect.height);

            dialog.style.transformOrigin = 'top left';
            const rev = dialog.animate(
                [
                    { transform: 'translate(0, 0) scale(1, 1)', opacity: 1 },
                    { transform: `translate(${dx}px, ${dy}px) scale(${sx}, ${sy})`, opacity: 0.35 }
                ],
                { duration: 300, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', fill: 'both' }
            );
            rev.finished.then(finishClose, finishClose);
        } else {
            const fade = dialog.animate(
                [
                    { opacity: 1, transform: 'scale(1)' },
                    { opacity: 0, transform: 'scale(0.95)' }
                ],
                { duration: 200, easing: 'ease-in', fill: 'both' }
            );
            fade.finished.then(finishClose, finishClose);
        }
    }

    function refreshIfOpen(getByIdFn, options = {}) {
        if (!state.overlay || !state.dialog || !state.openId || state.isClosing) return;
        const updated = typeof getByIdFn === 'function' ? getByIdFn(state.openId) : null;
        if (!updated) {
            cleanupImmediate();
            return;
        }
        const newSource = findCompactCardById(state.openId);
        if (newSource) {
            newSource.classList.add('is-expanding-source');
            state.sourceEl = newSource;
        }
        state.options = options;
        state.dialog.innerHTML = buildDialogHtml(updated, options);
        wireDialogEvents(updated, options);
    }

    window.HopeHavenExpandableSupportCard = {
        open,
        close,
        refreshIfOpen
    };
})();
