/* Shared browser-local stock and staff requests. Keep existing storage keys. */
(function () {
    'use strict';
    // Live stock, dispensations, and requisitions are loaded from PostgreSQL & SQL Server
    const DEFAULT_WARD_ITEMS = [];
    const DEFAULT_DISPENSATIONS = [];
    const DEFAULT_REQUISITIONS = [];


    const keys = {items: 'hopehaven_staff_inventory_v1', requests: 'hopehaven_staff_requisitions_v1', dispensations: 'hopehaven_staff_dispensations_v1'};
    const categories = ['Medical', 'Hygiene', 'Nutrition', 'Education', 'Linen'];
    const copy = value => JSON.parse(JSON.stringify(value));
    const text = value => String(value ?? '').trim();
    const normalize = value => text(value).toLowerCase();
    function read(key, fallback) {
        try {
            const raw = localStorage.getItem(key);
            if (raw !== null) {
                const value = JSON.parse(raw);
                if (Array.isArray(value)) return value;
            }
        } catch (_) { /* Use the shared examples when storage is unavailable. */ }
        return copy(fallback);
    }
    function write(key, value) { window.HopeHavenSync.write(key, JSON.stringify(value)); }
    function quantity(value, min = 0) {
        if (value === '' || value === null || value === undefined || !Number.isSafeInteger(Number(value)) || Number(value) < min) {
            throw new Error(min ? 'Enter a positive whole quantity.' : 'Enter a whole stock count of zero or more.');
        }
        return Number(value);
    }
    function required(value, label) {
        const result = text(value);
        if (!result) throw new Error(label + ' is required.');
        return result;
    }
    const store = {
        keys, categories,
        getItems() { return read(keys.items, []); },
        saveItems(items) { write(keys.items, items); },
        getRequisitions() { return read(keys.requests, []); },
        saveRequisitions(requests) { write(keys.requests, requests); },
        getDispensations() { return read(keys.dispensations, []); },
        saveDispensations(records) { write(keys.dispensations, records); },
        findItem(name, location) {
            return this.getItems().find(item => (normalize(item.name) === normalize(name) || normalize(item.id) === normalize(name))
                && (!location || normalize(item.location) === normalize(location)));
        },
        addItem(data) {
            const name = required(data.name, 'Item name');
            const location = text(data.location) || 'General Store';
            if (!categories.includes(data.category)) throw new Error('Choose a valid supply category.');
            if (this.findItem(name, location)) throw new Error('This item already exists in that location. Use Update Stock Count instead.');
            const items = this.getItems();
            const item = {id: window.HopeHavenSync.nextId(items, 'WINV'), name, location,
                category: data.category, unit: required(data.unit, 'Unit'),
                onHand: quantity(data.onHand), minThreshold: quantity(data.minThreshold),
                expiry: text(data.expiry), batchNo: text(data.batchNo), updatedBy: document.body?.dataset?.portalUserName || 'Staff', updatedAt: new Date().toISOString()};
            items.unshift(item);
            this.saveItems(items);
            return item;
        },
        updateCount(id, value, reason) {
            const items = this.getItems();
            const item = items.find(item => item.id === id);
            if (!item) throw new Error('This stock item no longer exists.');
            item.onHand = quantity(value);
            item.updatedBy = document.body?.dataset?.portalUserName || 'Staff';
            item.updatedAt = new Date().toISOString();
            item.countReason = required(reason, 'Reason');
            this.saveItems(items);
            return item;
        },
        createRequest(data) {
            const requests = this.getRequisitions();
            const name = required(data.item, 'Item needed');
            const destination = required(data.destination, 'Delivery location');
            if (!categories.includes(data.category)) throw new Error('Choose a valid supply category.');
            if (!['Normal', 'Urgent', 'Critical'].includes(data.priority)) throw new Error('Choose a valid priority.');
            const item = this.findItem(name, destination);
            const request = {id: window.HopeHavenSync.nextId(requests, 'REQ'),
                item: item?.name || name, itemId: item?.id || null, unit: item?.unit || 'units',
                qty: quantity(data.qty, 1), category: data.category, destination,
                priority: data.priority, notes: text(data.notes) || 'Routine stock request',
                requestedBy: text(data.requestedBy) || document.body?.dataset?.portalUserName || 'Staff',
                status: 'Pending', statusLabel: 'Awaiting Director Approval',
                time: new Date().toLocaleString('en-MY'), createdAt: new Date().toISOString()};
            requests.unshift(request);
            this.saveRequisitions(requests);
            return request;
        },
        decideRequest(id, decision, remarks) {
            if (!['Approved', 'Rejected'].includes(decision)) throw new Error('Choose approve or return request.');
            const requests = this.getRequisitions();
            const request = requests.find(request => request.id === id);
            if (!request) throw new Error('This request no longer exists.');
            if (request.status !== 'Pending') throw new Error('This request has already been reviewed.');
            if (decision === 'Rejected') required(remarks, 'Reason for returning the request');
            request.status = decision;
            request.statusLabel = decision === 'Approved' ? 'Approved by Director' : 'Returned by Director';
            request.directorRemarks = text(remarks);
            request.reviewedBy = document.body?.dataset?.portalUserName || 'Director';
            request.reviewedAt = new Date().toISOString();
            this.saveRequisitions(requests);
            return request;
        },
        receiveRequest(id) {
            const requests = this.getRequisitions();
            const request = requests.find(request => request.id === id);
            if (!request) throw new Error('This request no longer exists.');
            if (request.status === 'Received') return request;
            if (!['Approved', 'Dispatched'].includes(request.status)) throw new Error('The director must approve this request before stock can be received.');
            const items = this.getItems();
            let item = items.find(item => normalize(item.location) === normalize(request.destination)
                && (item.id === request.itemId || normalize(item.name) === normalize(request.item)));
            if (!item) {
                item = {id: window.HopeHavenSync.nextId(items, 'WINV'), name: request.item,
                    category: request.category, location: request.destination, unit: request.unit || 'units',
                    onHand: 0, minThreshold: 0, expiry: '', batchNo: ''};
                items.unshift(item);
            }
            item.receivedRequestIds = item.receivedRequestIds || [];
            // Keep receipt idempotent even if the request-status write fails after stock is saved.
            if (!item.receivedRequestIds.includes(id)) {
                const updated = quantity(item.onHand) + quantity(request.qty, 1);
                item.onHand = quantity(updated);
                item.receivedRequestIds.push(id);
                item.updatedAt = new Date().toISOString();
                this.saveItems(items);
            }
            request.status = 'Received';
            request.statusLabel = 'Received by Staff';
            request.receivedAt = new Date().toISOString();
            request.itemId = item.id;
            this.saveRequisitions(requests);
            return request;
        }
    };
    window.HopeHavenInventory = store;
})();
