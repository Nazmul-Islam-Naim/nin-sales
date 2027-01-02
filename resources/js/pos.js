// contract: 016-pos v2
// Cart state of the POS screen. All totals here are display only, in integer paisa (quantities in thousandths);
// InvoiceService recalculates everything on save.
const BN = '০১২৩৪৫৬৭৮৯';
const ascii = (v) => String(v ?? '').replace(/[০-৯]/g, (d) => BN.indexOf(d)).replace(/,/g, '').trim();
const scaled = (v, places) => {
    const m = ascii(v).match(/^(-?)(\d*)(?:\.(\d*))?$/);
    if (!m || (!m[2] && !m[3])) return 0;
    const n = Number(m[2] || 0) * 10 ** places + Number((m[3] || '').padEnd(places, '0').slice(0, places));
    return m[1] ? -n : n;
};
const paisa = (v) => scaled(v, 2);
const milli = (v) => scaled(v, 3);
const plain = (n, places) => (n / 10 ** places).toFixed(places);
const trimZeros = (s) => s.replace(/\.?0+$/, '');
const uuid = () => '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));
const read = (key, fallback) => {
    try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch (e) { return fallback; }
};
const write = (key, value) => {
    try { value === null ? localStorage.removeItem(key) : localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* private mode or full: the cart just is not persisted */ }
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('pos', (config) => {
        const keys = { cart: `pos.cart.${config.uid}`, last: `pos.last.${config.uid}`, recent: `pos.recent.${config.uid}` };

        return {
            rows: [],
            selected: -1,
            flash: null,
            retailer: null,
            discountType: 'amount',
            discountValue: '',
            received: null, // null = "all cash": follows the total
            token: config.token,
            pending: null, // saved cart waiting for "continue" or "discard"
            q: '',
            found: [],
            foundFor: '',
            hi: 0,
            prefixQty: null,
            queue: Promise.resolve(),
            rq: '',
            rfound: [],
            recent: read(keys.recent, []),
            quick: { shop_name: '', phone: '', area_id: '' },
            quickErrors: {},
            quickBusy: false,
            saving: false,
            error: '',
            errors: {},
            confirmText: '',
            approval: null, // {id, state, reason} of the request sent for this cart (spec 031)
            approvalNote: '',
            approvalError: '',
            asking: false,
            profile: config.profile,

            init() {
                const saved = read(keys.cart, null);
                if (saved?.rows?.length) this.pending = saved;
                window.Alpine.effect(() => {
                    const cart = this.snapshot();
                    const json = JSON.stringify(cart);
                    if (!this.pending) write(keys.cart, cart.rows.length || cart.retailerId ? JSON.parse(json) : null);
                });
                this.timer = setInterval(() => this.checkApproval(), 5000);
                this.focusScan();
            },
            destroy() { clearInterval(this.timer); },

            snapshot() {
                return { token: this.token, rows: this.rows, retailerId: this.retailer?.id ?? null, discountType: this.discountType, discountValue: this.discountValue, received: this.received, approval: this.approval };
            },

            // ---- display ----
            digits(v) { return config.bn ? String(v).replace(/\d/g, (d) => BN[d]) : String(v); },
            money(p) {
                const s = plain(Math.abs(p), 2).replace(/\B(?=(\d{3})+\.)/g, ',');
                return (p < 0 ? '−' : '') + '৳ ' + this.digits(s);
            },
            amount(v) { return this.money(paisa(v)); },
            qtyText(v) { return this.digits(trimZeros(String(v))); },
            gross(r) { return Math.round((milli(r.qty) * paisa(r.unit_price)) / 1000); },
            lineTotal(r) { return this.gross(r) - paisa(r.discount); },
            get subtotal() { return this.rows.reduce((t, r) => t + this.gross(r), 0); },
            get discountTotal() {
                const lines = this.rows.reduce((t, r) => t + paisa(r.discount), 0);
                const value = paisa(this.discountValue);
                return lines + (this.discountType === 'percent' ? Math.round(((this.subtotal - lines) * value) / 10000) : value);
            },
            // same split as VatService::shareDiscount: in proportion, the remainder on the last line
            get vatTotal() {
                const nets = this.rows.map((r) => this.lineTotal(r));
                const sum = nets.reduce((t, n) => t + n, 0);
                const discount = Math.max(this.discountTotal - this.rows.reduce((t, r) => t + paisa(r.discount), 0), 0);
                if (sum <= 0) return 0;
                const part = (n) => Math.round((n * discount) / sum);
                let left = discount;
                let shares = nets.map((n, i) => { const s = i === nets.length - 1 ? left : part(n); left -= s; return s; });
                if (shares.at(-1) < 0 || shares.at(-1) > nets.at(-1)) {
                    let run = 0;
                    shares = nets.map((n) => { run += n; return part(run) - part(run - n); });
                }
                return this.rows.reduce((t, r, i) => {
                    const rate = paisa(r.vat_rate);
                    return t + Math.round(((nets[i] - shares[i]) * rate) / (config.vatIncluded ? 10000 + rate : 10000));
                }, 0);
            },
            get total() { return this.subtotal - this.discountTotal + (config.vatIncluded ? 0 : this.vatTotal); },
            get receivedPaisa() { return this.received === null ? this.total : paisa(this.received); },
            get receivedText() { return this.received === null ? plain(this.total, 2) : this.received; },
            get change() { return Math.max(this.receivedPaisa - this.total, 0); },
            get dueAfter() { return paisa(this.retailer?.due) + this.total - Math.min(this.receivedPaisa, this.total); },
            get overLimit() { return !!this.retailer && this.dueAfter > paisa(this.retailer.limit); },
            isShort(r) {
                const need = this.rows.filter((x) => x.product_id === r.product_id).reduce((t, x) => t + Math.round((milli(x.qty) * milli(x.qty_in_base)) / 1000), 0);
                return need > milli(r.available_base);
            },
            get anyShort() { return this.rows.some((r) => this.isShort(r)); },
            get canSave() { return !this.saving && !this.pending && !!this.retailer && this.rows.length > 0 && !this.anyShort; },
            rowError(i) {
                return Object.entries(this.errors).filter(([k]) => k.startsWith(`items.${i}.`)).map(([, m]) => m).join(' ');
            },
            get otherErrors() { return Object.entries(this.errors).filter(([k]) => !k.startsWith('items.')).map(([, m]) => m); },

            // ---- helpers ----
            toast(type, message) { this.$dispatch('toast', { type, message }); },
            // by id and after a macrotask: called from the removed banner, $refs does not resolve and the panel is still inert
            focusScan() { setTimeout(() => document.getElementById('pos-scan')?.focus()); },
            async call(method, ...args) {
                try {
                    return await this.$wire.call(method, ...args);
                } catch (e) {
                    this.toast('bad', config.text.request_failed);
                    return null;
                }
            },

            // ---- scan and search ----
            split(raw) {
                const m = raw.match(/^\s*([\d০-৯]+(?:\.[\d০-৯]{1,3})?)\s*\*(.*)$/);
                return m ? { qty: ascii(m[1]), term: m[2].trim() } : { qty: null, term: raw.trim() };
            },
            async typed() {
                const { term } = this.split(this.q);
                if (!term) { this.found = []; return; }
                const rows = await this.call('lookup', term);
                if (rows && this.split(this.q).term === term) { this.found = rows; this.foundFor = term; this.hi = 0; }
            },
            move(step) { if (this.found.length) this.hi = (this.hi + step + this.found.length) % this.found.length; },
            enter() {
                const { qty, term } = this.split(this.q);
                if (!term) {
                    if (qty) { this.prefixQty = qty; this.q = ''; }
                    return;
                }
                const shown = this.foundFor === term && this.found.length ? { rows: this.found, hi: this.hi } : null;
                const amount = qty ?? this.prefixQty;
                this.q = '';
                this.found = [];
                this.prefixQty = null;
                // one at a time, so fast scans are added in scan order
                this.queue = this.queue.then(async () => {
                    const rows = shown?.rows ?? await this.call('lookup', term);
                    if (!rows) return;
                    const barcodeLike = /^[\d০-৯]{6,}$/.test(term);
                    const hit = rows.find((r) => r.exact) ?? rows.find((r) => r.sku === term) ?? (barcodeLike ? null : rows[shown?.hi ?? 0]);
                    if (hit) this.add(hit, amount);
                    else this.toast('bad', config.text.not_found.replace(':term', term));
                });
            },
            pick(row) {
                const qty = this.split(this.q).qty ?? this.prefixQty;
                this.q = '';
                this.found = [];
                this.prefixQty = null;
                this.add(row, qty);
                this.focusScan();
            },
            add(found, qty) {
                if (this.pending) return;
                const step = milli(qty ?? '1') || 1000;
                let row = this.rows.find((r) => r.unit_id === found.unit_id);
                if (row) {
                    row.qty = trimZeros(plain(milli(row.qty) + step, 3));
                    row.available_base = found.available_base;
                } else {
                    this.rows.push({ ...this.fresh(found), unit_price: found.price, qty: trimZeros(plain(step, 3)), discount: '' });
                }
                this.selected = this.rows.findIndex((r) => r.unit_id === found.unit_id);
                this.flash = found.unit_id;
                setTimeout(() => { if (this.flash === found.unit_id) this.flash = null; }, 900);
                this.toast('ok', config.text.added.replace(':name', found.name));
            },
            fresh(u) {
                return { unit_id: u.unit_id, product_id: u.product_id, name: u.name, sku: u.sku, unit_name: u.unit_name, qty_in_base: u.qty_in_base, price: u.price, available_base: u.available_base, vat_rate: u.vat_rate };
            },
            step(i, by) {
                const r = this.rows[i];
                if (!r) return;
                const next = milli(r.qty) + by * 1000;
                if (next > 0) r.qty = trimZeros(plain(next, 3));
            },
            remove(i) {
                this.rows.splice(i, 1);
                this.errors = {};
                this.selected = Math.min(this.selected, this.rows.length - 1);
            },
            async refresh() {
                if (!this.rows.length) return true;
                const fresh = await this.call('refreshUnits', this.rows.map((r) => r.unit_id));
                if (!fresh) return false;
                const byId = Object.fromEntries(fresh.map((u) => [u.unit_id, u]));
                const before = this.rows.length;
                this.rows = this.rows.filter((r) => byId[r.unit_id]).map((r) => ({
                    ...r, ...this.fresh(byId[r.unit_id]), unit_price: config.canPrice ? r.unit_price : byId[r.unit_id].price,
                }));
                if (this.rows.length < before) this.toast('warn', config.text.items_removed);
                return true;
            },

            // ---- saved cart ----
            async resume() {
                const saved = this.pending;
                this.rows = saved.rows;
                if (!await this.refresh()) { this.rows = []; return; }
                this.token = saved.token || this.token;
                this.discountType = saved.discountType;
                this.discountValue = saved.discountValue;
                this.received = saved.received;
                this.approval = saved.approval ?? null;
                if (saved.retailerId) await this.selectRetailer(saved.retailerId);
                this.pending = null;
                this.focusScan();
            },
            discard() {
                this.pending = null;
                this.focusScan();
            },
            clear() {
                this.reset(uuid());
                this.$dispatch('close-modal');
                this.focusScan();
            },
            reset(token) {
                Object.assign(this, { rows: [], selected: -1, retailer: null, discountType: 'amount', discountValue: '', received: null, token, error: '', errors: {}, q: '', found: [], rq: '', rfound: [], prefixQty: null, approval: null, approvalNote: '' });
            },

            // ---- retailer ----
            async searchRetailers() {
                const term = this.rq.trim();
                if (!term) { this.rfound = []; return; }
                const rows = await this.call('retailers', term);
                if (rows && this.rq.trim() === term) this.rfound = rows;
            },
            async selectRetailer(id) {
                const info = await this.call('retailerInfo', id);
                this.rq = '';
                this.rfound = [];
                if (info) this.setRetailer(info);
                else this.toast('warn', config.text.retailer_gone);
            },
            setRetailer(info) {
                this.retailer = info;
                this.recent = [{ id: info.id, name: info.name }, ...this.recent.filter((r) => r.id !== info.id)].slice(0, 5);
                write(keys.recent, this.recent);
            },
            openQuickAdd() {
                this.quick = { shop_name: this.rq.trim(), phone: '', area_id: '' };
                this.quickErrors = {};
                this.$dispatch('open-modal', 'pos-quick-add');
            },
            async quickAdd() {
                if (this.quickBusy) return;
                this.quickBusy = true;
                const res = await this.call('quickAdd', { ...this.quick });
                this.quickBusy = false;
                if (!res) return;
                if (!res.ok) { this.quickErrors = res.errors; return; }
                this.setRetailer(res.retailer);
                this.rq = '';
                this.rfound = [];
                this.$dispatch('close-modal');
                this.focusScan();
            },

            // ---- credit approval (spec 031) ----
            async askApproval() {
                if (this.asking) return;
                this.asking = true;
                this.approvalError = '';
                const res = await this.call('askApproval', this.payload(false), this.approvalNote);
                this.asking = false;
                if (!res) return;
                if (res.status === 'ok') {
                    this.approval = res.approval;
                    this.$dispatch('close-modal');
                } else {
                    this.approvalError = Object.values(res.errors || {})[0] ?? res.message;
                }
            },
            async checkApproval() {
                if (this.approval?.state !== 'pending' || this.pending) return;
                const id = this.approval.id;
                let now;
                try { now = await this.$wire.call('approvalStatus', id); } catch (e) { return; } // silent: the next round asks again
                if (this.approval?.id === id) this.approval = now;
            },

            // ---- save and print ----
            payload(confirmed) {
                return {
                    retailer_id: this.retailer.id,
                    token: this.token,
                    items: this.rows.map((r) => ({ unit_id: r.unit_id, quantity: r.qty, unit_price: r.unit_price, discount: r.discount })),
                    discount_type: this.discountType,
                    discount_value: this.discountValue,
                    received: this.receivedText,
                    confirmed,
                };
            },
            async save(confirmed = false) {
                if (!this.canSave) return;
                this.saving = true;
                this.error = '';
                this.errors = {};
                await this.queue; // a scan still being looked up belongs to this sale
                const res = await this.call('save', this.payload(confirmed));
                this.saving = false;
                if (!res) return;
                if (res.status === 'confirm') {
                    this.confirmText = res.message;
                    this.$dispatch('open-modal', 'pos-confirm');
                } else if (res.status === 'approval') {
                    this.approvalError = '';
                    this.$dispatch('open-modal', 'pos-approval');
                } else if (res.status === 'error') {
                    this.error = res.message;
                    this.errors = res.errors || {};
                    await this.refresh(); // show the stock as it is now
                } else {
                    this.reset(res.next_token);
                    this.toast('ok', config.text.saved.replace(':no', res.invoice_no));
                    if (res.print_url) {
                        write(keys.last, res.print_url);
                        this.print(res.print_url);
                    }
                    this.focusScan();
                }
            },
            // A hidden frame instead of window.open: no popup blocker, and the print page calls print() itself.
            print(url) {
                this.$refs.printArea.replaceChildren();
                const frame = document.createElement('iframe');
                frame.title = config.text.print_frame;
                frame.tabIndex = -1;
                frame.className = 'fixed bottom-0 right-0 size-0 border-0';
                frame.addEventListener('load', () => frame.contentWindow.addEventListener('afterprint', () => { window.focus(); this.focusScan(); }));
                frame.src = this.profile ? `${url}?profile=${this.profile}` : url;
                this.$refs.printArea.append(frame);
                this.focusScan();
            },
            reprint() {
                const url = read(keys.last, null);
                if (url) this.print(url);
                else this.toast('info', config.text.no_last);
            },

            // ---- shortcuts ----
            keydown(e) {
                if (e.ctrlKey || e.metaKey || e.altKey) return;
                const fkey = ['F2', 'F4', 'F8', 'F9'].includes(e.key);
                if (fkey) e.preventDefault();
                if (document.querySelector('[role=dialog]:not([style*="display: none"])') || this.pending) return;

                if (e.key === 'F2') this.save();
                else if (e.key === 'F4') this.$refs.retailer.focus();
                else if (e.key === 'F8') { this.$refs.received.focus(); this.$refs.received.select(); }
                else if (e.key === 'F9') this.reprint();
                else if (e.key === 'Escape') {
                    if (this.found.length || this.rfound.length || this.q) { this.found = []; this.rfound = []; this.q = ''; }
                    // deferred: x-modal's own Esc listener runs after this one and would close it again
                    else if (this.rows.length) setTimeout(() => this.$dispatch('open-modal', 'pos-clear'));
                } else if (['Delete', '+', '-'].includes(e.key)) {
                    // not while typing elsewhere; the always-focused scan field counts only when empty
                    const t = e.target;
                    const typing = t.matches?.('input, textarea, select') && !(t === this.$refs.scan && this.q === '');
                    if (typing || this.selected < 0) return;
                    e.preventDefault();
                    if (e.key === 'Delete') this.remove(this.selected);
                    else this.step(this.selected, e.key === '+' ? 1 : -1);
                }
            },
        };
    });
});
