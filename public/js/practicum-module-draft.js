window.moduleDraftEditor = () => ({
    timers: new Map(), jobs: new Map(), approved: new WeakSet(),
    mark(form) {
        form.dataset.dirty = '1';
        this.status(form, 'Belum tersimpan');
        clearTimeout(this.timers.get(form));
        this.timers.set(form, setTimeout(() => this.save(form).catch(() => {}), 600));
    },
    status(form, message, error = false) {
        const label = form.querySelector('[data-save-status]');
        if (label) { label.textContent = message; label.style.color = error ? '#DF1C41' : '#666D80'; }
    },
    async save(form) {
        clearTimeout(this.timers.get(form));
        if (this.jobs.has(form)) {
            await this.jobs.get(form);
            return this.save(form);
        }
        if (form.dataset.dirty !== '1') return;
        if (!form.checkValidity()) {
            this.status(form, 'Lengkapi judul dan urutan modul.', true);
            throw new Error('Input belum valid');
        }
        const data = new FormData(form);
        form.dataset.dirty = '0';
        this.status(form, 'Menyimpan…');
        const job = (async () => {
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: data, credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || response.redirected) throw new Error(Object.values(result.errors || {}).flat()[0] || 'Gagal menyimpan. Periksa koneksi atau muat ulang halaman.');
                this.status(form, form.dataset.dirty === '1' ? 'Belum tersimpan' : 'Tersimpan');
            } catch (error) {
                form.dataset.dirty = '1';
                this.status(form, error.message, true);
                throw error;
            } finally { this.jobs.delete(form); }
        })();
        this.jobs.set(form, job);
        await job;
        if (form.dataset.dirty === '1') return this.save(form);
    },
    async submit(event) {
        const form = event.target;
        if (form.matches('[data-draft-autosave]')) {
            event.preventDefault(); this.save(form).catch(() => {}); return;
        }
        if (this.approved.has(form)) { this.approved.delete(form); return; }
        const rows = [...this.$el.querySelectorAll('[data-draft-autosave]')];
        if (!rows.some(row => row.dataset.dirty === '1' || this.jobs.has(row))) return;
        event.preventDefault();
        const button = event.submitter;
        if (button) button.disabled = true;
        try {
            await Promise.all(rows.map(row => this.save(row)));
            this.approved.add(form);
            if (button) button.disabled = false;
            form.requestSubmit(button || undefined);
        } catch (_) {
            if (button) button.disabled = false;
            rows.find(row => row.dataset.dirty === '1')?.reportValidity();
        }
    }
});
