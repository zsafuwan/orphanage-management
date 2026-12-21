/**
 * HopeHaven Orphanage Management System
 * Shared Welfare Requisitions & Multi-Tier Approvals Store
 * Workflow: Staff submits -> Director approves/rejects -> Admin approves/rejects -> Result visible to Director & Staff
 * File: public/js/portal/welfare-store.js
 */

(function() {
    'use strict';

    const STORAGE_KEY = 'hopehaven_welfare_requests_v2';

    // Live welfare requests are loaded from SQL Server via sqlsrv-welfare.js
    const SEED_REQUESTS = [];

    window.HopeHavenWelfareStore = {
        getAll: function() {
            try {
                const stored = localStorage.getItem(STORAGE_KEY);
                if (stored) {
                    const parsed = JSON.parse(stored);
                    if (Array.isArray(parsed)) return parsed;
                }
            } catch (e) {
                console.error('Error reading welfare store:', e);
            }
            return [];
        },

        saveAll: function(list) {
            try {
                window.HopeHavenSync.write(STORAGE_KEY, JSON.stringify(list));
            } catch (e) {
                console.error('Error saving welfare store:', e);
                throw e;
            }
        },

        getById: function(id) {
            const list = this.getAll();
            return list.find(r => r.id === id) || null;
        },

        // STAGE 1 — STAFF: Register support request (sent to Director first)
        createRequest: function(data) {
            const list = this.getAll();
            const newId = window.HopeHavenSync.nextId(list, 'WR');

            const newTicket = {
                id: newId,
                title: data.title || 'Welfare Assistance Request',
                category: data.category || 'General Welfare',
                beneficiaryName: data.beneficiaryName || 'Resident Ward',
                beneficiaryId: data.beneficiaryId || 'CH-General',
                dorm: data.dorm || 'Main Orphanage Dorm',
                urgency: data.urgency || 'Standard',
                cost: parseFloat(data.cost) || 0,
                lineItems: data.lineItems || [],
                justification: data.justification || 'Logged by caregiver on duty.',
                requestedBy: data.requestedBy || document.body?.dataset?.portalUserName || 'Caregiver',
                requestedDate: 'Today · Just now',
                status: 'Pending Director Approval',
                directorDecision: null,
                adminDecision: null
            };

            list.unshift(newTicket);
            this.saveAll(list);
            return newTicket;
        },

        // STAGE 2A — DIRECTOR: Approve and forward to Admin
        directorApproveRequest: function(id, directorName, remarks) {
            const list = this.getAll();
            const ticket = list.find(t => t.id === id);
            if (!ticket || ticket.status !== 'Pending Director Approval') return null;

            ticket.status = 'Pending Admin Approval';
            ticket.directorDecision = {
                decision: 'Approved',
                reviewedBy: directorName || document.body?.dataset?.portalUserName || 'Director',
                decisionDate: new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) + ' · Forwarded to Admin',
                remarks: remarks || 'Approved by Director and forwarded to Admin for final decision.'
            };

            this.saveAll(list);
            return ticket;
        },

        // STAGE 2B — DIRECTOR: Reject (not sent to Admin)
        directorRejectRequest: function(id, directorName, reason) {
            const list = this.getAll();
            const ticket = list.find(t => t.id === id);
            if (!ticket || ticket.status !== 'Pending Director Approval') return null;

            ticket.status = 'Rejected by Director';
            ticket.directorDecision = {
                decision: 'Rejected',
                reviewedBy: directorName || document.body?.dataset?.portalUserName || 'Director',
                decisionDate: new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) + ' · Rejected',
                remarks: reason || 'Rejected during Director review.'
            };

            this.saveAll(list);
            return ticket;
        },

        // STAGE 3A — ADMIN: Final Approval (only after Director approved)
        approveRequest: function(id, adminName, fundingSource, remarks) {
            const list = this.getAll();
            const ticket = list.find(t => t.id === id);
            if (!ticket || ticket.status !== 'Pending Admin Approval') return null;

            ticket.status = 'Approved';
            ticket.adminDecision = {
                decision: 'Approved',
                approvedBy: adminName || document.body?.dataset?.portalUserName || 'Admin',
                decisionDate: new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) + ' · Approved',
                fundingSource: fundingSource || 'Orphanage Emergency Healthcare Fund',
                remarks: remarks || 'Approved by Admin for full payment and procurement.',
                disbursementRef: `DISB-${Math.floor(1000 + Math.random() * 9000)}`
            };

            this.saveAll(list);
            return ticket;
        },

        // STAGE 3B — ADMIN: Final Rejection (only after Director approved)
        rejectRequest: function(id, adminName, reason) {
            const list = this.getAll();
            const ticket = list.find(t => t.id === id);
            if (!ticket || ticket.status !== 'Pending Admin Approval') return null;

            ticket.status = 'Rejected by Admin';
            ticket.adminDecision = {
                decision: 'Rejected',
                approvedBy: adminName || document.body?.dataset?.portalUserName || 'Admin',
                decisionDate: new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) + ' · Rejected',
                fundingSource: 'N/A',
                remarks: reason || 'Rejected after Admin review.',
                disbursementRef: null
            };

            this.saveAll(list);
            return ticket;
        }
    };

})();
