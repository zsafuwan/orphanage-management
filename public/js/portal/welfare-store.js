/**
 * HopeHaven Orphanage Management System
 * Shared Welfare Requisitions & Multi-Tier Approvals Store
 * Workflow: Staff submits -> Director approves/rejects -> Admin approves/rejects -> Result visible to Director & Staff
 * File: public/js/portal/welfare-store.js
 */

(function() {
    'use strict';

    const STORAGE_KEY = 'hopehaven_welfare_requests_v2';

    const SEED_REQUESTS = [
        {
            id: 'WR-2026-045',
            title: 'Pediatric Asthma Ultrasonic Spacer & Nebulizer Chamber',
            category: 'Medical / Surgical',
            beneficiaryName: 'Maya Cruz',
            beneficiaryId: 'CH-2024-001',
            dorm: 'St. Clare Cottage',
            urgency: 'Emergency',
            cost: 85.00,
            lineItems: [
                { item: 'AeroChamber Plus Flow-Vu Spacer', cost: 45.00 },
                { item: 'Replacement Silicone Mask (Child Size)', cost: 22.00 },
                { item: 'Sterile Saline Nebule Solution (20x2.5ml)', cost: 18.00 }
            ],
            justification: 'Maya developed recurrent nighttime wheezing during the seasonal temperature drop. Her previous spacer has a micro-crack causing medication loss.',
            requestedBy: 'Nurse Mary (Active Caregiver)',
            requestedDate: 'Today · 08:30 AM',
            status: 'Pending Director Approval',
            directorDecision: null,
            adminDecision: null
        },
        {
            id: 'WR-2026-044',
            title: 'Secondary School Exam Review Books & Scientific Calculators',
            category: 'Education & Tuition',
            beneficiaryName: 'Elijah Liam Ramos',
            beneficiaryId: 'CH-2022-008',
            dorm: 'St. Francis Boys Hall',
            urgency: 'High',
            cost: 117.00,
            lineItems: [
                { item: 'Casio Scientific Calculator fx-570EX', cost: 28.00 },
                { item: '3x Algebra & Trigonometry Workbooks', cost: 54.00 },
                { item: 'Physics SPM Syllabus Comprehensive Guide', cost: 35.00 }
            ],
            justification: 'Elijah is entering mid-year national mock evaluations. Lacks personal scientific calculator for trigonometry and physics practical exams.',
            requestedBy: 'Mr. David Tan (Lead Educator)',
            requestedDate: '2026-10-18',
            status: 'Pending Admin Approval',
            directorDecision: {
                decision: 'Approved',
                reviewedBy: 'Sister Sarah (Orphanage Director)',
                decisionDate: '2026-10-18 15:10',
                remarks: 'Verified exam timetable. Approved and forwarded to Admin for education budget release.'
            },
            adminDecision: null
        },
        {
            id: 'WR-2026-042',
            title: 'Emergency Pediatric Dental Extraction & Cavity Surgery',
            category: 'Medical / Surgical',
            beneficiaryName: 'Maya Cruz',
            beneficiaryId: 'CH-2024-001',
            dorm: 'St. Clare Cottage',
            urgency: 'Emergency',
            cost: 445.00,
            lineItems: [
                { item: 'Pediatric Oral Surgeon Specialist Consultation', cost: 120.00 },
                { item: '2x Molar Extraction & Local Anesthesia', cost: 280.00 },
                { item: 'Post-op Amoxicillin & Analgesic Syrup', cost: 45.00 }
            ],
            justification: 'Maya presented with acute molar abscess preventing sleep and normal feeding. Immediate surgical extraction required.',
            requestedBy: 'Nurse Jenny Adams',
            requestedDate: '2026-10-16',
            status: 'Approved',
            directorDecision: {
                decision: 'Approved',
                reviewedBy: 'Sister Sarah (Orphanage Director)',
                decisionDate: '2026-10-16 09:30 AM',
                remarks: 'Urgent dental care confirmed by clinic referral. Endorsed for Admin approval.'
            },
            adminDecision: {
                decision: 'Approved',
                approvedBy: 'Sister Grace (Orphanage Admin)',
                decisionDate: '2026-10-16 11:45 AM',
                fundingSource: 'Orphanage Emergency Healthcare Fund',
                remarks: 'Approved unconditionally. Hospital escort assigned to Volunteer Sarah.',
                disbursementRef: 'DISB-MED-2026-089'
            }
        },
        {
            id: 'WR-2026-039',
            title: 'Thermal Quilts & Flannel Sheet Sets for Boys Hall',
            category: 'Clothing & Bedding',
            beneficiaryName: 'St. Francis Boys Hall (Dorm 2)',
            beneficiaryId: 'FAC-DORM-02',
            dorm: 'St. Francis Boys Hall',
            urgency: 'Standard',
            cost: 576.00,
            lineItems: [
                { item: '12x Heavyweight Fleece Quilts', cost: 360.00 },
                { item: '12x Flannel Bed Sheet Sets', cost: 216.00 }
            ],
            justification: 'Seasonal temperature drop in hillside facility. Ensuring all boys have insulated bedding.',
            requestedBy: 'Brother Luke (Facility Caregiver)',
            requestedDate: '2026-10-10',
            status: 'Approved',
            directorDecision: {
                decision: 'Approved',
                reviewedBy: 'Sister Sarah (Orphanage Director)',
                decisionDate: '2026-10-10 17:00',
                remarks: 'Confirmed bedding shortage in Boys Hall. Forwarded to Admin.'
            },
            adminDecision: {
                decision: 'Approved',
                approvedBy: 'Sister Grace (Orphanage Admin)',
                decisionDate: '2026-10-11 14:00',
                fundingSource: 'General Orphanage Welfare Allocation',
                remarks: 'Approved with central storeroom stock drawing under Voucher VCH-882.',
                disbursementRef: 'DISB-BED-2026-034'
            }
        },
        {
            id: 'WR-2026-031',
            title: 'Custom Orthopedic Supportive Footwear & Arch Insoles',
            category: 'Medical / Surgical',
            beneficiaryName: 'Kenji Sato',
            beneficiaryId: 'CH-2025-019',
            dorm: 'St. Francis Boys Hall',
            urgency: 'Standard',
            cost: 160.00,
            lineItems: [
                { item: 'Orthopedic Support Running Shoes', cost: 110.00 },
                { item: 'Custom Arch Support Silicone Insoles', cost: 50.00 }
            ],
            justification: 'Kenji reported discomfort during physical education classes.',
            requestedBy: 'Nurse Mary (Active Caregiver)',
            requestedDate: '2026-09-28',
            status: 'Rejected by Admin',
            directorDecision: {
                decision: 'Approved',
                reviewedBy: 'Sister Sarah (Orphanage Director)',
                decisionDate: '2026-09-28 14:00',
                remarks: 'Caregiver assessment verified. Forwarded to Admin for procurement check.'
            },
            adminDecision: {
                decision: 'Rejected',
                approvedBy: 'Sister Grace (Orphanage Admin)',
                decisionDate: '2026-09-29 16:20',
                fundingSource: 'N/A',
                remarks: 'Declined for external purchase. Please draw from the unissued orthopedic shoe inventory donated by Beacon Medical Logistics in Storeroom Bay 3 first.',
                disbursementRef: null
            }
        }
    ];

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
            const seeds = JSON.parse(JSON.stringify(SEED_REQUESTS));
            this.saveAll(seeds);
            return seeds;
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
                requestedBy: data.requestedBy || 'Nurse Mary (Active Caregiver)',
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
                reviewedBy: directorName || 'Sister Sarah (Orphanage Director)',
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
                reviewedBy: directorName || 'Sister Sarah (Orphanage Director)',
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
                approvedBy: adminName || 'Sister Grace (Orphanage Admin)',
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
                approvedBy: adminName || 'Sister Grace (Orphanage Admin)',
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
