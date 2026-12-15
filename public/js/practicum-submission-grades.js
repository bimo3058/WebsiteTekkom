window.submissionGradeSelection = function (editable) {
    return {
        editable, changed: {}, selected: [], selecting: false, anchor: null,
        bulkOpen: false, bulkValue: '', bulkError: '',
        get hasChanges() { return Object.values(this.changed).some(Boolean); },
        ids() { return [...this.$refs.submissionScoreTable.querySelectorAll('[data-submission-grade-id]')].map(cell => cell.dataset.submissionGradeId); },
        begin(id, event) {
            if (!this.editable || event.target.closest('input,button,a')) return;
            event.preventDefault();
            if (!event.shiftKey || this.anchor === null) this.anchor = id;
            this.selecting = true;
            this.extend(id);
        },
        extend(id) {
            if (!this.selecting) return;
            const ids = this.ids(), start = ids.indexOf(this.anchor), end = ids.indexOf(id);
            if (start < 0 || end < 0) return;
            this.selected = ids.slice(Math.min(start, end), Math.max(start, end) + 1);
        },
        finish() {
            if (!this.selecting) return;
            this.selecting = false;
            if (this.selected.length > 1) this.openBulk();
        },
        toggle(id) {
            if (!this.editable) return;
            this.selected = this.selected.includes(id) ? this.selected.filter(value => value !== id) : [...this.selected, id];
        },
        openBulk() {
            if (!this.editable || !this.selected.length) return;
            this.bulkValue = ''; this.bulkError = ''; this.bulkOpen = true;
            this.$nextTick(() => this.$refs.submissionBulkValue?.focus());
        },
        closeBulk() { this.bulkOpen = false; this.bulkError = ''; this.selected = []; this.anchor = null; },
        applyBulk() {
            const value = String(this.bulkValue).trim();
            if (!/^\d{1,3}$/.test(value) || Number(value) > 100) {
                this.bulkError = 'Masukkan nilai bulat antara 0–100.';
                return;
            }
            if (!this.editable || !this.selected.length) return;
            this.$dispatch('submission-bulk-score', { ids: [...this.selected], value: String(Number(value)) });
            this.closeBulk();
        },
    };
};
